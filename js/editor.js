/*
 * nkfish_tab 後台視覺編排頁（純 JS，不用 jQuery，不依賴外部資源）。
 *
 * 結構（後續任務在對應區段擴充）：
 *   1. 工具函式
 *   2. create(root, opts)：建立一個編輯器實例
 *      2.1 請求佇列 request()：一次只送一個、每個回應後換上新 token、收不到回應時顯示重新整理提示並清空佇列
 *      2.2 提示 notify()：成功 role=status 3 秒消失、失敗 role=alert 需手動關閉；ask()：頁內確認對話框
 *      2.6 deleteItem(itemId)：刪除流程（確認框 -> item_delete -> 更新預覽）
 *      2.3 預覽 setPreview()、點頁籤換預覽 selectTab()、history.replaceState
 *      2.4 快速新增頁籤 quickAdd()
 *      2.5 攔截預覽內連結點擊，點項目時發出 ntbe:item-select（3.5 的編輯面板由此接手）
 *   3. 擴充點：NkfishTabEditor.use(fn) 註冊擴充模組，fn(editor) 在每個實例建立後呼叫
 *      （3.4 拖曳、3.5 編輯面板、3.6 批次網址、3.7 拖檔都用 use 掛上去，不改本檔核心）
 *   4. 對外物件 window.NkfishTabEditor 與自動啟動
 *
 * 實例對外 API（editor.*）：
 *   request(fields)        排入佇列送 POST，回 Promise；fields 可為物件（陣列值重複送出同一鍵，例：{'ids[]': [1,2]}）
 *                          或 FormData（token 由佇列附上）。resolve 為伺服器 JSON（ok 為 true 或 false 都 resolve）；
 *                          收不到回應時 reject（err.fatal === true，提示已顯示，呼叫端不必再提示）。
 *   getToken()             目前持有的 token
 *   setPreview(html)       換掉預覽 HTML 並發出 ntbe:preview-updated
 *   selectTab(tabId)       切換頁籤（送 preview、更新左欄與網址）
 *   addTabRow(tab)         在左欄尾端加一列頁籤（tab：{tab_id, title}）
 *   notify(type, msg, o)   type：'success' | 'error'；o.refresh 為 true 時附重新整理按鈕；失敗提示有關閉鈕
 *   ask(o)                 頁內對話框，o：{title, message, okText, cancelText, danger}；回 Promise<boolean>
 *   deleteItem(id, title?) 刪除項目（先問再送 item_delete）；回 Promise<boolean>
 *   state                  { zoneId, tabId }
 * 3.4 拖曳排序（由內建擴充 sortModule 掛上）：
 *   snapshotOrder(kind, container)         拖曳前記下順序：回 { ids, entries }（entries 為每個元素與其原父層）
 *   saveOrder(kind, container, snapshot)   依 container 目前 DOM 順序送出；kind 為 'tab'（container=頁籤列 ul）或
 *                                          'item'（container=預覽區）。順序沒變不送請求（resolve null）；失敗或收不到回應時
 *                                          還原成 snapshot 的順序並提示；成功提示「排序已儲存」。回 Promise<boolean>
 *   bindSortable()                         （重新）綁定拖曳；window.Sortable 不存在時不綁，其餘功能照常
 * 3.5 項目編輯面板（由內建擴充 panelModule 掛上；內容來自 #ntbe-panel-template）：
 *   closePanel(opts)       關閉面板；曾送過草稿預覽就重新取得已儲存的預覽（opts.restore === false 不取、opts.noFocus 不移焦點）
 *   後端：item_get（取現值）、preview + draft[...]（250 ms 去抖，只換預覽）、item_save（FormData，錯誤顯示在欄位旁）
 * 3.6 批次貼網址（batchModule）：batchCreate(text)  links_parse 分類 -> 對 ok 逐筆 link_add -> 逐行更新 -> 重載預覽並提示「新增 N 筆、略過 M 筆」
 * 3.8 截圖補抓（thumbRetryModule）：watchThumb(tabId, itemId)  item_save／link_add 回 thumb=waiting 時登記；12 秒後對各頁籤送 thumb_retry，
 *   仍 waiting 的每 12 秒再送，每個 id 最多送 5 次；captured 且該頁籤是目前頁籤時用回應的預覽 HTML 更新預覽；gave_up 移除。
 *   登記依頁籤分開（A 頁籤的 id 只會連同 A 的 tab_id 送出）；全域只排一個計時器，一輪結束才排下一輪。
 * 3.7 拖檔上傳（uploadModule）：uploadFiles(files, tabId)  一次最多 10 個，超過或超過 uploadLimit 的略過；逐檔 FormData 送 file_add
 * root 上的事件（CustomEvent，bubbles）：ntbe:preview-updated、ntbe:item-select（detail.itemId、detail.element）、
 *   ntbe:tab-added（detail.tab）、ntbe:tab-selected（detail.tabId）
 */
(function (global) {
  'use strict';

  // ---------- 1. 工具函式 ----------
  function qs(root, sel) { return root.querySelector(sel); }
  function qsa(root, sel) { return Array.prototype.slice.call(root.querySelectorAll(sel)); }

  // 把 fields 組成請求本文：form 編碼（URLSearchParams）或 FormData；token 一律放在本文
  function buildBody(fields, token) {
    var isForm = typeof global.FormData !== 'undefined' && fields instanceof global.FormData;
    if (isForm) {
      fields.set('XOOPS_TOKEN_REQUEST', token);
      return fields;
    }
    var body = new global.URLSearchParams();
    Object.keys(fields || {}).forEach(function (k) {
      var v = fields[k];
      if (Array.isArray(v)) {
        v.forEach(function (x) { body.append(k, String(x)); });
      } else if (v !== undefined && v !== null) {
        body.append(k, String(v));
      }
    });
    body.set('XOOPS_TOKEN_REQUEST', token);
    return body;
  }

  // ---------- 2. 編輯器實例 ----------
  function create(root, opts) {
    opts = opts || {};
    var doc = root.ownerDocument;
    var win = doc.defaultView || global;
    var doFetch = opts.fetch || function () { return win.fetch.apply(win, arguments); };
    var reload = opts.reload || function () { win.location.reload(); };
    var navigate = opts.navigate || function (url) { win.location.href = url; };
    var ajaxUrl = root.getAttribute('data-ajax') || 'ajax.php';
    var msg = {
      busy: root.getAttribute('data-msg-busy') || '',
      connFail: root.getAttribute('data-msg-conn-fail') || 'Connection failed',
      refresh: root.getAttribute('data-msg-refresh') || 'Reload',
      tabAdded: root.getAttribute('data-msg-tab-added') || '',
      error: root.getAttribute('data-msg-error') || 'Error',
      close: root.getAttribute('data-msg-close') || 'Close',
      ok: root.getAttribute('data-msg-ok') || 'OK',
      cancel: root.getAttribute('data-msg-cancel') || 'Cancel',
      deleteTitle: root.getAttribute('data-msg-delete-title') || 'Delete "%s"?',
      deleteBody: root.getAttribute('data-msg-delete-body') || 'This cannot be undone.',
      deleteOk: root.getAttribute('data-msg-delete-ok') || 'Delete',
      deleted: root.getAttribute('data-msg-deleted') || 'Deleted',
      orderSaved: root.getAttribute('data-msg-order-saved') || 'Order saved',
      dragHandle: root.getAttribute('data-msg-drag-handle') || 'Drag to reorder'
    };
    var editor = {
      root: root,
      state: {
        zoneId: parseInt(root.getAttribute('data-zone-id'), 10) || 0,
        tabId: parseInt(root.getAttribute('data-tab-id'), 10) || 0
      },
      uploadLimit: parseInt(root.getAttribute('data-upload-limit'), 10) || 0
    };

    // 失敗提示（依語系顯示）：先用錯誤碼對應的 data-msg-err-*（隨目前語系輸出）；沒有對應屬性才用伺服器訊息 res.message；
    // 兩者都沒有用 fallback／通用訊息。%s 以 data-upload-limit 換算的大小填入（file_size）；上限未知時略過該屬性。
    // scope 選填：同一個錯誤碼在不同對象有不同文字（title_required 對頁籤與項目），先找 data-msg-err-<scope>-<碼>
    editor.errMessage = function (res, fallback, scope) {
      var errs = res && res.errors;
      if (errs && errs.length) {
        var key = String(errs[0]).replace(/_/g, '-');
        var t = (scope && root.getAttribute('data-msg-err-' + scope + '-' + key)) || root.getAttribute('data-msg-err-' + key) || '';
        if (t) {
          if (t.indexOf('%s') < 0) { return t; }
          if (editor.uploadLimit > 0) { return t.replace(/%s/g, fmtSize(editor.uploadLimit)); }
        }
      }
      if (res && res.message) { return res.message; }
      return fallback || msg.error;
    };

    function fire(name, detail) {
      var ev;
      if (typeof win.CustomEvent === 'function') {
        ev = new win.CustomEvent(name, { bubbles: true, detail: detail || {} });
      } else {
        ev = doc.createEvent('CustomEvent');
        ev.initCustomEvent(name, true, false, detail || {});
      }
      root.dispatchEvent(ev);
    }

    // ---- 2.2 提示（成功：role=status、3 秒消失；失敗：role=alert、需手動關閉）----
    var noticeBox = qs(root, '#ntbe-notices');
    editor.notify = function (type, text, o) {
      o = o || {};
      if (!noticeBox) { return null; }
      var isErr = type === 'error';
      var n = doc.createElement('div');
      n.className = 'ntbe-notice ntbe-toast ' + (isErr ? 'is-error ntbe-toast-error' : 'is-success ntbe-toast-success');
      n.setAttribute('role', isErr ? 'alert' : 'status');
      var span = doc.createElement('span');
      span.className = 'ntbe-notice-text ntbe-toast-text';
      span.textContent = text;
      n.appendChild(span);
      function dismiss() { if (n.parentNode) { n.parentNode.removeChild(n); } }
      if (o.refresh) {
        var b = doc.createElement('button');
        b.type = 'button';
        b.className = 'ntbe-notice-refresh ntbe-toast-btn';
        b.textContent = msg.refresh;
        b.addEventListener('click', function () { reload(); });
        n.appendChild(b);
      }
      if (isErr) {
        var x = doc.createElement('button');
        x.type = 'button';
        x.className = 'ntbe-toast-close';
        x.setAttribute('aria-label', msg.close);
        x.innerHTML = '<i class="fa fa-times" aria-hidden="true"></i>';
        x.addEventListener('click', dismiss);
        n.appendChild(x);
      }
      noticeBox.appendChild(n);
      if (!isErr && o.autoClose !== false) { win.setTimeout(dismiss, 3000); }
      return n;
    };

    // ---- 2.2b 頁內對話框 ask(options)：回 Promise<boolean>（按確定 true；取消、Esc、點背景 false）----
    // options：{ title, message, okText, cancelText, danger }。role=alertdialog、aria-modal、焦點預設在取消、Tab 在框內循環
    var openDialog = null;
    var dialogSeq = 0;
    editor.ask = function (o) {
      o = o || {};
      if (openDialog) { openDialog(false); }
      var id = 'ntbe-dlg-' + (++dialogSeq);
      var prevFocus = doc.activeElement;
      return new Promise(function (resolve) {
        var back = doc.createElement('div');
        back.className = 'ntbe-dialog-backdrop';
        var box = doc.createElement('div');
        box.className = 'ntbe-dialog';
        box.setAttribute('role', 'alertdialog');
        box.setAttribute('aria-modal', 'true');
        box.setAttribute('aria-labelledby', id + '-t');
        box.setAttribute('aria-describedby', id + '-d');
        var h = doc.createElement('h2');
        h.className = 'ntbe-dialog-title';
        h.id = id + '-t';
        h.textContent = o.title || '';
        var p = doc.createElement('p');
        p.className = 'ntbe-dialog-text';
        p.id = id + '-d';
        p.textContent = o.message || '';
        var bar = doc.createElement('div');
        bar.className = 'ntbe-dialog-actions';
        var cancel = doc.createElement('button');
        cancel.type = 'button';
        cancel.className = 'ntbe-btn ntbe-btn-outline ntbe-dialog-cancel';
        cancel.textContent = o.cancelText || msg.cancel;
        var ok = doc.createElement('button');
        ok.type = 'button';
        ok.className = 'ntbe-btn ' + (o.danger ? 'ntbe-btn-danger' : 'ntbe-btn-primary') + ' ntbe-dialog-ok';
        if (o.danger) { ok.innerHTML = '<i class="fa fa-trash" aria-hidden="true"></i> '; }
        ok.appendChild(doc.createTextNode(o.okText || msg.ok));
        bar.appendChild(cancel);
        bar.appendChild(ok);
        box.appendChild(h);
        box.appendChild(p);
        box.appendChild(bar);
        back.appendChild(box);

        function close(result) {
          if (openDialog !== close) { return; }
          openDialog = null;
          doc.removeEventListener('keydown', onKey, true);
          if (back.parentNode) { back.parentNode.removeChild(back); }
          if (prevFocus && prevFocus.focus) { try { prevFocus.focus(); } catch (ex) { /* 原焦點元素已不存在 */ } }
          resolve(result);
        }
        function onKey(ev) {
          if (ev.key === 'Escape' || ev.key === 'Esc') {
            ev.preventDefault();
            close(false);
          } else if (ev.key === 'Tab') {
            if (ev.shiftKey && doc.activeElement === cancel) { ev.preventDefault(); ok.focus(); }
            else if (!ev.shiftKey && doc.activeElement === ok) { ev.preventDefault(); cancel.focus(); }
            else if (!box.contains(doc.activeElement)) { ev.preventDefault(); cancel.focus(); }
          }
        }
        cancel.addEventListener('click', function () { close(false); });
        ok.addEventListener('click', function () { close(true); });
        back.addEventListener('click', function (ev) { if (ev.target === back) { close(false); } });
        openDialog = close;
        doc.addEventListener('keydown', onKey, true);
        root.appendChild(back);
        cancel.focus();
      });
    };

    // ---- 2.1 請求佇列 ----
    var token = root.getAttribute('data-token') || '';
    var queue = [];      // { fields, resolve, reject }
    var running = false;
    var broken = false;  // 收不到回應後為 true：token 已失去同步，之後的請求直接拒絕
    editor.getToken = function () { return token; };

    function setBusy(on) {
      root.classList.toggle('is-busy', on);
      root.setAttribute('aria-busy', on ? 'true' : 'false');
    }

    function fatal(err) {
      broken = true;
      var pending = queue.splice(0, queue.length); // 清空佇列
      var e = err instanceof Error ? err : new Error('request failed');
      e.fatal = true;
      editor.notify('error', msg.connFail, { refresh: true });
      pending.forEach(function (p) { p.reject(e); });
      return e;
    }

    function pump() {
      if (running) { return; }
      var job = queue.shift();
      if (!job) { setBusy(false); return; }
      running = true;
      setBusy(true);
      var p;
      try {
        p = Promise.resolve(doFetch(ajaxUrl, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'X-Requested-With': 'XMLHttpRequest' },
          body: buildBody(job.fields, token)
        })).then(function (res) { return res.json(); });
      } catch (ex) {
        p = Promise.reject(ex);
      }
      p.then(function (data) {
        if (!data || typeof data !== 'object') { throw new Error('bad response'); }
        if (typeof data.token === 'string' && data.token !== '') {
          token = data.token;
          root.setAttribute('data-token', token);
        }
        running = false;
        if (data.ok === false && data.errors && data.errors.indexOf && (data.errors.indexOf('token') >= 0 || data.errors.indexOf('no_permission') >= 0)) {
          // token 過期或權限不足：之後的請求都會失敗，提示重新整理並清空佇列
          var pending = queue.splice(0, queue.length);
          editor.notify('error', editor.errMessage(data), { refresh: true });
          broken = true;
          pending.forEach(function (q) { var e = new Error('token'); e.fatal = true; q.reject(e); });
        }
        job.resolve(data);
        pump();
      }, function (err) {
        running = false;
        var e = fatal(err);
        job.reject(e);
        setBusy(false);
      });
    }

    editor.request = function (fields) {
      return new Promise(function (resolve, reject) {
        if (broken) {
          var e = new Error('editor is not usable, reload required');
          e.fatal = true;
          reject(e);
          return;
        }
        queue.push({ fields: fields || {}, resolve: resolve, reject: reject });
        pump();
      });
    };

    // ---- 2.3 預覽與頁籤切換 ----
    var previewArea = qs(root, '#ntbe-preview-area');
    var tabList = qs(root, '#ntbe-tablist');

    // HTML 頁籤：目前頁籤由預覽外框的 data-content-type 判斷，其他頁籤由左側列表的 data-content-type 判斷
    editor.isHtmlTab = function (tabId) {
      tabId = parseInt(tabId, 10) || 0;
      if (tabId && tabId !== editor.state.tabId) {
        var li = qs(root, '.ntbe-tab[data-tab-id="' + tabId + '"]');
        return !!li && li.getAttribute('data-content-type') === 'html';
      }
      return !!(previewArea && qs(previewArea, '[data-content-type="html"]'));
    };
    // 目前頁籤為 HTML 時隱藏批次貼上（按鈕與展開的輸入框）
    function syncHtmlTab() {
      var h = editor.isHtmlTab(editor.state.tabId);
      var bar = qs(root, '#ntbe-toolbar');
      var box = qs(root, '#ntbe-batch');
      var btn = qs(root, '#ntbe-batch-open');
      if (bar) { bar.hidden = h; }
      if (btn) { btn.hidden = h; }
      if (h) {
        if (box) { box.hidden = true; }
        if (btn) { btn.setAttribute('aria-expanded', 'false'); }
      }
    }

    editor.setPreview = function (html) {
      if (!previewArea) { return; }
      previewArea.innerHTML = html;
      syncHtmlTab();
      fire('ntbe:preview-updated', { tabId: editor.state.tabId });
    };
    syncHtmlTab();

    function markCurrent(tabId) {
      qsa(root, '.ntbe-tab').forEach(function (li) {
        var cur = parseInt(li.getAttribute('data-tab-id'), 10) === tabId;
        li.classList.toggle('is-current', cur);
        var a = qs(li, '.ntbe-tab-link');
        if (a) {
          if (cur) { a.setAttribute('aria-current', 'true'); } else { a.removeAttribute('aria-current'); }
        }
      });
    }

    function replaceUrl(tabId) {
      try {
        var u = new win.URL(win.location.href);
        u.searchParams.set('zone_id', String(editor.state.zoneId));
        u.searchParams.set('tab_id', String(tabId));
        win.history.replaceState({ tabId: tabId }, '', u.pathname + u.search + u.hash);
      } catch (ex) { /* 網址更新失敗不影響操作 */ }
    }

    var switchSeq = 0; // 只套用最後一次點選的回應
    editor.selectTab = function (tabId) {
      tabId = parseInt(tabId, 10) || 0;
      if (!tabId) { return Promise.resolve(null); }
      var my = ++switchSeq;
      return editor.request({ op: 'preview', tab_id: tabId }).then(function (res) {
        if (my !== switchSeq) { return res; }
        if (!res || res.ok !== true || !res.data) {
          editor.notify('error', editor.errMessage(res));
          return res;
        }
        editor.state.tabId = tabId;
        root.setAttribute('data-tab-id', String(tabId));
        markCurrent(tabId);
        editor.setPreview(res.data.html);
        replaceUrl(tabId);
        fire('ntbe:tab-selected', { tabId: tabId });
        return res;
      }, function () { return null; });
    };

    if (tabList) {
      tabList.addEventListener('click', function (ev) {
        var t = ev.target;
        var link = t && t.closest ? t.closest('.ntbe-tab-link') : null;
        if (!link || !tabList.contains(link)) { return; }
        if (ev.button > 0 || ev.ctrlKey || ev.metaKey || ev.shiftKey) { return; } // 讓使用者可用新分頁開
        ev.preventDefault();
        var li = link.closest('.ntbe-tab');
        editor.selectTab(li ? li.getAttribute('data-tab-id') : 0);
      });
    }

    // ---- 2.4 快速新增頁籤 ----
    editor.addTabRow = function (tab) {
      var tpl = qs(root, '#ntbe-tab-template');
      if (!tpl || !tabList) { return null; }
      var frag = tpl.content ? tpl.content.cloneNode(true) : tpl.cloneNode(true);
      var li = qs(frag, '.ntbe-tab');
      li.setAttribute('data-tab-id', String(tab.tab_id));
      qs(li, '.ntbe-tab-title').textContent = tab.title;
      qs(li, '.ntbe-tab-link').setAttribute('href', (root.getAttribute('data-editor-url') || 'editor.php') + '?zone_id=' + editor.state.zoneId + '&tab_id=' + tab.tab_id);
      var gear = qs(li, '.ntbe-tab-gear');
      gear.setAttribute('href', (gear.getAttribute('data-href-base') || 'tab.php?op=tab_edit&tab_id=') + tab.tab_id);
      tabList.appendChild(li);
      return li;
    };

    var quickForm = qs(root, '#ntbe-quick-form');
    var quickInput = qs(root, '#ntbe-quick-title');
    var quickBtn = qs(root, '#ntbe-quick-btn');
    editor.quickAdd = function (title) {
      title = String(title || '').trim();
      if (!title) { return Promise.resolve(null); }
      if (quickBtn) { quickBtn.disabled = true; }
      var wasEmpty = tabList && qsa(tabList, '.ntbe-tab').length === 0;
      return editor.request({ op: 'tab_add', zone_id: editor.state.zoneId, title: title }).then(function (res) {
        if (!res || res.ok !== true || !res.data || !res.data.tab) {
          editor.notify('error', editor.errMessage(res, '', 'tab'));
          return res;
        }
        editor.addTabRow(res.data.tab);
        if (quickInput) { quickInput.value = ''; }
        editor.notify('success', msg.tabAdded);
        fire('ntbe:tab-added', { tab: res.data.tab });
        if (wasEmpty) { editor.selectTab(res.data.tab.tab_id); } // 原本沒有頁籤：直接顯示新頁籤的預覽
        return res;
      }, function () { return null; }).then(function (r) {
        if (quickBtn) { quickBtn.disabled = false; }
        return r;
      });
    };
    if (quickForm) {
      quickForm.addEventListener('submit', function (ev) {
        ev.preventDefault();
        editor.quickAdd(quickInput ? quickInput.value : '');
      });
    }

    // ---- 專區下拉：選了就導向（沒有 JS 時用表單的切換按鈕）----
    var zoneSel = qs(root, '#ntbe-zone-select');
    if (zoneSel) {
      zoneSel.addEventListener('change', function () {
        navigate((root.getAttribute('data-editor-url') || 'editor.php') + '?zone_id=' + encodeURIComponent(zoneSel.value));
      });
    }

    // ---- 2.5 攔截預覽內的連結點擊 ----
    if (previewArea) {
      previewArea.addEventListener('click', function (ev) {
        var t = ev.target;
        if (!t || !t.closest) { return; }
        var anchor = t.closest('a');
        // HTML 頁籤的「編輯頁籤內容」連結要真的開啟頁籤表單，不攔截
        if (anchor && anchor.id === 'ntbe-html-edit') { return; }
        var itemEl = t.closest('[data-item-id]');
        if (anchor || itemEl) { ev.preventDefault(); }
        if (itemEl) {
          fire('ntbe:item-select', { itemId: parseInt(itemEl.getAttribute('data-item-id'), 10) || 0, element: itemEl });
        }
      });
    }

    // ---- 2.6 刪除項目：開確認框 -> 確認後送 item_delete -> 以回傳的 html 更新預覽 ----
    // 回 Promise<boolean>：true = 已刪除；false = 取消或失敗（失敗已提示）。3.5 的面板刪除鈕呼叫本函式
    editor.deleteItem = function (itemId, itemTitle) {
      itemId = parseInt(itemId, 10) || 0;
      if (!itemId) { return Promise.resolve(false); }
      if (!itemTitle && previewArea) {
        var el = qs(previewArea, '[data-item-id="' + itemId + '"]');
        itemTitle = el ? el.textContent.replace(/\s+/g, ' ').trim() : '';
      }
      return editor.ask({
        title: msg.deleteTitle.replace('%s', itemTitle || ('#' + itemId)),
        message: msg.deleteBody,
        okText: msg.deleteOk,
        cancelText: msg.cancel,
        danger: true
      }).then(function (yes) {
        if (!yes) { return false; }
        return editor.request({ op: 'item_delete', item_id: itemId }).then(function (res) {
          if (!res || res.ok !== true || !res.data) {
            var errs = res && res.errors;
            if (!(errs && errs.indexOf && (errs.indexOf('token') >= 0 || errs.indexOf('no_permission') >= 0))) {
              editor.notify('error', editor.errMessage(res)); // token／權限錯誤已由請求佇列提示
            }
            return false;
          }
          if (typeof res.data.html === 'string') { editor.setPreview(res.data.html); }
          editor.notify('success', msg.deleted);
          fire('ntbe:item-deleted', { itemId: itemId });
          return true;
        }, function () { return false; });
      });
    };

    return editor;
  }

  // ---------- 3. 擴充點 ----------
  var modules = [];
  var instances = [];
  function use(fn) {
    modules.push(fn);
    instances.forEach(function (ed) { fn(ed); });
  }

  // 3.4 拖曳排序：只以把手（.ntbe-handle）拖曳，放開即送出整串順序，失敗時還原
  // 範圍：頁籤列為單一清單；預覽的項目依樣式分成多個群組容器（.ntb-items／.ntb-tiles／.ntb-grid；分欄清單版面只有一個 .ntb-collist），
  // 群組共用同一個 Sortable group，可跨群組拖曳，送出的是整個頁籤全部項目由上而下（DOM 順序）的 id；
  // 成功後以回傳的 html 換預覽，由伺服器重新依樣式成組
  function sortModule(editor) {
    var root = editor.root;
    var doc = root.ownerDocument;
    var tabList = qs(root, '#ntbe-tablist');
    var previewArea = qs(root, '#ntbe-preview-area');
    var label = root.getAttribute('data-msg-drag-handle') || 'Drag to reorder';
    var savedMsg = root.getAttribute('data-msg-order-saved') || 'Order saved';
    var errMsg = root.getAttribute('data-msg-error') || 'Error';
    var sorters = [];
    var tabSorter = null;

    function idAttr(kind) { return kind === 'tab' ? 'data-tab-id' : 'data-item-id'; }
    function elementsOf(kind, container) {
      return kind === 'tab' ? qsa(container, '.ntbe-tab') : qsa(container, '[data-item-id]');
    }
    function idsOf(kind, container) {
      return elementsOf(kind, container).map(function (el) { return parseInt(el.getAttribute(idAttr(kind)), 10) || 0; });
    }

    editor.snapshotOrder = function (kind, container) {
      var els = elementsOf(kind, container);
      return {
        ids: idsOf(kind, container),
        entries: els.map(function (el) { return { el: el, parent: el.parentNode }; })
      };
    };

    function restore(snapshot) {
      // 依原本的整體順序逐一接回原父層：每個父層內的順序即還原為拖曳前
      snapshot.entries.forEach(function (e) { e.parent.appendChild(e.el); });
    }

    function same(a, b) {
      if (a.length !== b.length) { return false; }
      for (var i = 0; i < a.length; i++) { if (a[i] !== b[i]) { return false; } }
      return true;
    }

    editor.saveOrder = function (kind, container, snapshot) {
      if (!container) { return Promise.resolve(false); }
      snapshot = snapshot || { ids: [], entries: [] };
      var ids = idsOf(kind, container);
      if (same(ids, snapshot.ids)) { return Promise.resolve(null); } // 順序沒變
      var fields = kind === 'tab'
        ? { op: 'tab_order', zone_id: editor.state.zoneId, 'ids[]': ids }
        : { op: 'item_order', tab_id: editor.state.tabId, 'ids[]': ids };
      return editor.request(fields).then(function (res) {
        if (res && res.ok === true) {
          if (kind === 'item' && res.data && typeof res.data.html === 'string') { editor.setPreview(res.data.html); }
          editor.notify('success', savedMsg);
          return true;
        }
        restore(snapshot);
        var errs = res && res.errors;
        var mismatch = !!(errs && errs.indexOf && errs.indexOf('order_mismatch') >= 0);
        var fatalErr = !!(errs && errs.indexOf && (errs.indexOf('token') >= 0 || errs.indexOf('no_permission') >= 0));
        if (!fatalErr) { editor.notify('error', editor.errMessage(res, errMsg), { refresh: mismatch }); } // token／權限錯誤已由請求佇列提示
        if (mismatch && kind === 'item' && editor.state.tabId) { editor.selectTab(editor.state.tabId); } // 重載預覽
        return false;
      }, function () {
        restore(snapshot); // 收不到回應：提示已由請求佇列顯示
        return false;
      });
    };

    // 為頁籤列與預覽項目補上拖曳把手（預覽每次換新後重做）
    function addHandle(el) {
      if (!el.querySelector || el.querySelector(':scope > .ntbe-handle')) { return; }
      var h = doc.createElement('span');
      h.className = 'ntbe-handle';
      h.setAttribute('role', 'img');
      h.setAttribute('aria-label', label);
      h.setAttribute('title', label);
      h.innerHTML = '<i class="fa fa-bars" aria-hidden="true"></i>';
      h.addEventListener('click', function (ev) { ev.preventDefault(); ev.stopPropagation(); }); // 點把手不開編輯面板、不導向
      el.insertBefore(h, el.firstChild);
    }
    function ensureHandles() {
      if (tabList) { qsa(tabList, '.ntbe-tab').forEach(function (li) { addHandle(li); }); }
      if (previewArea) { qsa(previewArea, '[data-item-id]').forEach(function (el) { addHandle(el); }); }
    }

    function bindSortable() {
      ensureHandles();
      sorters.forEach(function (s) { try { s.destroy(); } catch (ex) { /* 元素已被換掉 */ } });
      sorters = []; // 只放預覽群組的實例（預覽每次換新都要重綁）；頁籤列的實例在 tabSorter，只建一次
      var S = global.Sortable;
      if (!S || typeof S.create !== 'function') { return; }
      var snap = null;
      function opts(kind, container, extra) {
        var o = {
          handle: '.ntbe-handle',
          draggable: kind === 'tab' ? '.ntbe-tab' : '[data-item-id]',
          animation: 150,
          ghostClass: 'ntbe-ghost',
          onStart: function () { snap = editor.snapshotOrder(kind, container); },
          onEnd: function () {
            var s = snap;
            snap = null;
            if (s) { editor.saveOrder(kind, container, s); }
          }
        };
        Object.keys(extra || {}).forEach(function (k) { o[k] = extra[k]; });
        return o;
      }
      if (tabList && !tabSorter) { tabSorter = S.create(tabList, opts('tab', tabList)); }
      if (previewArea) {
        qsa(previewArea, '.ntb-items, .ntb-tiles, .ntb-grid, .ntb-collist').forEach(function (grp) {
          sorters.push(S.create(grp, opts('item', previewArea, { group: 'ntbe-items' })));
        });
      }
    }
    editor.bindSortable = bindSortable;

    root.addEventListener('ntbe:preview-updated', bindSortable);
    root.addEventListener('ntbe:tab-added', function () { ensureHandles(); });
    bindSortable();
  }
  use(sortModule);

  // 3.5 項目編輯面板：點預覽項目 -> item_get 取現值 -> 右側面板；改樣式／色票／標題／推薦人／說明時 250 ms 後送
  // op=preview 的 draft[...]（只換預覽、不寫入）；儲存以 FormData 送 item_save；取消／關閉／Esc 時若曾送過草稿，
  // 重新取得已儲存的預覽（不帶 draft）。面板內容來自 #ntbe-panel-template，文字來自 root 的 data-msg-*
  function panelModule(editor) {
    var root = editor.root;
    var doc = root.ownerDocument;
    var win = doc.defaultView || global;
    var panel = qs(root, '#ntbe-panel');
    var tpl = qs(root, '#ntbe-panel-template');
    var previewArea = qs(root, '#ntbe-preview-area');
    if (!panel || !tpl || !previewArea) { return; }
    var DRAFT_DELAY = 250; // 規格要求 300 ms 內送出
    var DRAFT_FIELDS = ['title', 'description', 'display_style', 'color', 'recommender'];
    var FIELD_OF = {
      title_required: 'title', title_too_long: 'title', url_invalid: 'url', style_invalid: 'display_style',
      color_invalid: 'color', recommender_too_long: 'recommender',
      file_required: 'file', file_type: 'file', file_size: 'file', file_upload: 'file', file_dir: 'file', file_move: 'file',
      thumb_type: 'thumb_file', thumb_size: 'thumb_file', thumb_upload: 'thumb_file'
    };
    function attr(name, dflt) { return root.getAttribute('data-msg-' + name) || dflt || ''; }
    var cur = null;       // { itemId, item, form, dirty, timer, saving, mySeq }
    var previewSeq = 0;   // 只套用最後一次草稿預覽的回應；關閉面板時遞增使在途回應作廢

    function fmtSize(b) {
      if (!b) { return ''; }
      return b >= 1048576 ? (Math.round(b / 104857.6) / 10) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB';
    }
    function errText(code) {
      var t = attr('err-' + String(code).replace(/_/g, '-'), '');
      if (!t) { return attr('error', 'Error') || 'Error'; }
      return t.replace('%s', fmtSize(editor.uploadLimit));
    }
    function isFatalCode(errs) {
      return !!(errs && errs.indexOf && (errs.indexOf('token') >= 0 || errs.indexOf('no_permission') >= 0));
    }

    // ---- 欄位錯誤 ----
    function fieldBox(form, name) { return qs(form, '.ntbe-field[data-field="' + name + '"]'); }
    function clearErrors(form, names) {
      (names || ['title', 'url', 'file', 'description', 'display_style', 'color', 'recommender', 'thumb_file']).forEach(function (n) {
        var box = fieldBox(form, n);
        if (!box) { return; }
        var err = qs(box, '.ntbe-field-error');
        if (err) { err.textContent = ''; err.hidden = true; }
        qsa(box, 'input, select, textarea').forEach(function (c) {
          c.removeAttribute('aria-invalid');
          c.removeAttribute('aria-describedby');
        });
      });
      if (!names) {
        var fe = qs(form, '.ntbe-form-error');
        if (fe) { fe.textContent = ''; fe.hidden = true; }
      }
    }
    // codes：伺服器回的錯誤碼陣列；回第一個出錯的輸入元素（供移焦點）
    function showErrors(form, codes) {
      var byField = {};
      var general = [];
      (codes || []).forEach(function (c) {
        var f = FIELD_OF[c];
        if (f && fieldBox(form, f)) { (byField[f] = byField[f] || []).push(errText(c)); }
        else { general.push(errText(c)); }
      });
      var first = null;
      Object.keys(byField).forEach(function (f) {
        var box = fieldBox(form, f);
        var err = qs(box, '.ntbe-field-error');
        err.textContent = byField[f].join(' ');
        err.hidden = false;
        qsa(box, 'input, select, textarea').forEach(function (c) {
          c.setAttribute('aria-invalid', 'true');
          c.setAttribute('aria-describedby', err.id);
        });
        if (!first) { first = qs(box, 'input, select, textarea'); }
      });
      if (general.length) {
        var fe = qs(form, '.ntbe-form-error');
        fe.textContent = general.join(' ');
        fe.hidden = false;
      }
      return first;
    }

    // ---- 預覽標記與焦點 ----
    function previewEl(id) { return qs(previewArea, '[data-item-id="' + id + '"]'); }
    function markSelected() {
      qsa(previewArea, '.ntbe-selected').forEach(function (e) { e.classList.remove('ntbe-selected'); });
      if (cur) {
        var el = previewEl(cur.itemId);
        if (el) { el.classList.add('ntbe-selected'); }
      }
    }
    root.addEventListener('ntbe:preview-updated', markSelected);

    // ---- 取回已儲存的預覽（不帶 draft）----
    function restorePreview() {
      if (!editor.state.tabId) { return Promise.resolve(null); }
      return editor.request({ op: 'preview', tab_id: editor.state.tabId }).then(function (res) {
        if (res && res.ok === true && res.data && typeof res.data.html === 'string') { editor.setPreview(res.data.html); }
        return res;
      }, function () { return null; });
    }

    // opts.restore === false：不重新取預覽（預覽已被別的動作換成最新狀態）；opts.noFocus：不把焦點還給預覽項目
    function closePanel(opts) {
      opts = opts || {};
      if (!cur) { return; }
      var c = cur;
      cur = null;
      previewSeq++;
      if (c.timer) { win.clearTimeout(c.timer); }
      panel.hidden = true;
      panel.classList.remove('is-open');
      panel.innerHTML = '';
      qsa(previewArea, '.ntbe-selected').forEach(function (e) { e.classList.remove('ntbe-selected'); });
      if (c.dirty && opts.restore !== false) {
        restorePreview();
      } else if (editor.previewStale && opts.restore !== false) {
        restorePreview(); // 面板開著時背景補抓到了截圖：關閉後補上最新預覽
      }
      editor.previewStale = false;
      if (!opts.noFocus) {
        var el = previewEl(c.itemId);
        var a = el ? (qs(el, 'a') || el) : null;
        if (a && a.focus) { try { a.focus(); } catch (ex) { /* 元素已換掉 */ } }
      }
    }
    editor.closePanel = closePanel;
    editor.isPanelOpen = function () { return !!cur; };

    // ---- 草稿預覽 ----
    function draftFields(form) {
      var f = { op: 'preview', tab_id: editor.state.tabId, 'draft[item_id]': cur.itemId };
      DRAFT_FIELDS.forEach(function (n) {
        if (n === 'color') {
          var r = qs(form, 'input[name="color"]:checked');
          f['draft[color]'] = r ? r.value : '';
        } else {
          f['draft[' + n + ']'] = form.elements[n].value;
        }
      });
      return f;
    }
    function sendDraft() {
      var c = cur;
      if (!c || !c.form) { return; }
      c.timer = null;
      var my = ++previewSeq;
      editor.request(draftFields(c.form)).then(function (res) {
        if (cur !== c || my !== previewSeq) { return; }
        if (res && res.ok === true && res.data && typeof res.data.html === 'string') {
          clearErrors(c.form, DRAFT_FIELDS);
          editor.setPreview(res.data.html);
        } else if (res && !isFatalCode(res.errors)) {
          showErrors(c.form, res.errors); // 草稿不合法：預覽維持上一版，欄位旁顯示原因
        }
      }, function () { /* 收不到回應：提示已由請求佇列顯示 */ });
    }
    function scheduleDraft() {
      if (!cur || !cur.form) { return; }
      cur.dirty = true;
      if (cur.timer) { win.clearTimeout(cur.timer); }
      cur.timer = win.setTimeout(sendDraft, DRAFT_DELAY);
    }

    // ---- 儲存 ----
    function buildSaveData(c) {
      var form = c.form;
      var fd = new win.FormData();
      fd.append('op', 'item_save');
      fd.append('item_id', String(c.itemId));
      fd.append('tab_id', String(c.item.tab_id || editor.state.tabId));
      ['title', 'description', 'display_style', 'recommender'].forEach(function (n) { fd.append(n, form.elements[n].value); });
      var r = qs(form, 'input[name="color"]:checked');
      fd.append('color', r ? r.value : '');
      fd.append('enabled', form.elements.enabled.checked ? '1' : '0');
      if (c.item.type === 'file') {
        var file = form.elements.file;
        if (file && file.files && file.files[0]) { fd.append('file', file.files[0]); }
      } else {
        fd.append('url', form.elements.url.value);
        fd.append('new_window', form.elements.new_window.checked ? '1' : '0');
        if (form.elements.thumb_recapture.checked) { fd.append('thumb_recapture', '1'); }
      }
      var tf = form.elements.thumb_file;
      if (tf && tf.files && tf.files[0]) { fd.append('thumb_file', tf.files[0]); }
      if (form.elements.thumb_remove.checked) { fd.append('thumb_remove', '1'); }
      return fd;
    }
    function saveItem() {
      var c = cur;
      if (!c || !c.form || c.saving) { return Promise.resolve(null); }
      c.saving = true;
      if (c.timer) { win.clearTimeout(c.timer); c.timer = null; }
      clearErrors(c.form);
      var btn = qs(c.form, '[data-act="save"]');
      if (btn) { btn.disabled = true; }
      var saveTab = editor.state.tabId; // 送出當下的頁籤（回應回來時使用者可能已切換）
      return editor.request(buildSaveData(c)).then(function (res) {
        c.saving = false;
        if (btn) { btn.disabled = false; }
        if (res && res.ok === true && res.data) {
          c.dirty = false;
          if (typeof res.data.html === 'string') { editor.setPreview(res.data.html); }
          if (res.data.thumb === 'waiting' && editor.watchThumb) { editor.watchThumb(saveTab, res.data.item_id); }
          editor.notify('success', attr('panel-saved', 'Saved'));
          if (cur === c) { loadItem(c); } // 重讀現值：縮圖、檔名、清掉已選的檔案
          return true;
        }
        if (cur === c && res && !isFatalCode(res.errors)) {
          var first = showErrors(c.form, res.errors);
          if (first && first.focus) { first.focus(); }
        }
        return false;
      }, function () {
        c.saving = false;
        if (btn) { btn.disabled = false; }
        return false;
      });
    }

    // ---- 上移／下移（與拖曳同一套規則：改 DOM 順序後用 saveOrder 送出整串）----
    function moveBy(dir) {
      var c = cur;
      if (!c || typeof editor.saveOrder !== 'function') { return Promise.resolve(null); }
      var els = qsa(previewArea, '[data-item-id]');
      var el = previewEl(c.itemId);
      var idx = els.indexOf(el);
      var other = idx < 0 ? null : els[idx + dir];
      if (!el || !other) { return Promise.resolve(null); }
      var snap = editor.snapshotOrder('item', previewArea);
      if (dir < 0) { other.parentNode.insertBefore(el, other); }
      else { other.parentNode.insertBefore(el, other.nextSibling); }
      return editor.saveOrder('item', previewArea, snap).then(function (ok) {
        if (ok === true && cur === c && c.dirty) { scheduleDraft(); } // 預覽被換成已儲存狀態：把草稿再套回去
        return ok;
      });
    }

    // ---- 帶入欄位 ----
    function populate(c, item) {
      var form = c.form;
      c.item = item;
      var isFile = item.type === 'file';
      qsa(form, '[data-only]').forEach(function (e) { e.hidden = e.getAttribute('data-only') !== item.type; });
      form.elements.title.value = item.title;
      form.elements.description.value = item.description;
      form.elements.display_style.value = item.display_style;
      qsa(form, 'input[name="color"]').forEach(function (r) { r.checked = r.value === item.color; });
      form.elements.recommender.value = item.recommender;
      form.elements.enabled.checked = !!item.enabled;
      if (isFile) {
        qs(form, '.ntbe-file-name').textContent = item.orig_name + (item.size_label ? ' (' + item.size_label + ')' : '');
        form.elements.file.value = '';
      } else {
        form.elements.url.value = item.url;
        form.elements.new_window.checked = !!item.new_window;
        form.elements.thumb_recapture.checked = false;
      }
      form.elements.thumb_file.value = '';
      form.elements.thumb_remove.checked = false;
      var img = qs(form, '.ntbe-thumb-img');
      if (item.thumb_url) {
        img.src = item.thumb_url + (item.thumb_url.indexOf('?') >= 0 ? '&' : '?') + 't=' + Date.now();
        img.hidden = false;
      } else {
        img.removeAttribute('src');
        img.hidden = true;
      }
      qs(form, '.ntbe-thumb-source').textContent = item.thumb_source === 'manual' ? attr('thumb-manual') : (item.thumb_source === 'auto' ? attr('thumb-auto') : '');
      qs(form, '.ntbe-thumb-none').hidden = !!item.thumb_url;
      qs(form, '.ntbe-thumb-wait').hidden = !item.thumb_waiting;
      qs(form, '.ntbe-thumb-remove').hidden = !item.has_thumb;
      var loading = qs(panel, '.ntbe-panel-loading');
      if (loading) { loading.hidden = true; }
      form.hidden = false;
    }
    function loadItem(c) {
      return editor.request({ op: 'item_get', item_id: c.itemId }).then(function (res) {
        if (cur !== c) { return res; }
        if (!res || res.ok !== true || !res.data || !res.data.item) {
          if (!isFatalCode(res && res.errors)) { editor.notify('error', editor.errMessage(res, attr('error', 'Error'))); }
          closePanel({ restore: false });
          return res;
        }
        populate(c, res.data.item);
        markSelected();
        var t = c.form.elements.title;
        if (t && t.focus) { t.focus(); }
        return res;
      }, function () { if (cur === c) { closePanel({ restore: false }); } return null; });
    }

    // ---- 開啟 ----
    function openPanel(itemId) {
      if (!itemId) { return; }
      if (cur && cur.itemId === itemId) {
        var t0 = cur.form && cur.form.elements.title;
        if (t0 && t0.focus) { t0.focus(); }
        return;
      }
      if (cur) { closePanel({ noFocus: true }); } // 換另一個項目：放棄未存的草稿並還原預覽
      panel.innerHTML = '';
      panel.appendChild(tpl.content ? tpl.content.cloneNode(true) : tpl.cloneNode(true));
      var c = { itemId: itemId, item: null, form: qs(panel, '.ntbe-panel-form'), dirty: false, timer: null, saving: false };
      cur = c;
      panel.hidden = false;
      void panel.offsetWidth; // 先排版再加 class，滑入動畫才會播放
      panel.classList.add('is-open');
      markSelected();
      var head = qs(panel, '.ntbe-panel-title');
      if (head && head.focus) { head.focus(); }
      c.form.addEventListener('input', function (ev) {
        if (ev.target && DRAFT_FIELDS.indexOf(ev.target.name) >= 0) { scheduleDraft(); }
      });
      c.form.addEventListener('change', function (ev) {
        if (ev.target && DRAFT_FIELDS.indexOf(ev.target.name) >= 0) { scheduleDraft(); }
      });
      c.form.addEventListener('submit', function (ev) { ev.preventDefault(); saveItem(); });
      loadItem(c);
    }

    panel.addEventListener('click', function (ev) {
      var b = ev.target && ev.target.closest ? ev.target.closest('[data-act]') : null;
      if (!b || !cur) { return; }
      var act = b.getAttribute('data-act');
      if (act === 'close' || act === 'cancel') { ev.preventDefault(); closePanel(); }
      else if (act === 'move-up') { ev.preventDefault(); moveBy(-1); }
      else if (act === 'move-down') { ev.preventDefault(); moveBy(1); }
      else if (act === 'delete') {
        ev.preventDefault();
        var c = cur;
        editor.deleteItem(c.itemId, c.item ? c.item.title : '').then(function (yes) {
          if (yes && cur === c) { closePanel({ restore: false, noFocus: true }); }
        });
      }
    });
    root.addEventListener('keydown', function (ev) {
      if ((ev.key === 'Escape' || ev.key === 'Esc') && cur && !ev.defaultPrevented) {
        ev.preventDefault();
        closePanel();
      }
    });
    root.addEventListener('ntbe:item-select', function (ev) { openPanel(ev.detail && ev.detail.itemId); });
    root.addEventListener('ntbe:tab-selected', function () { closePanel({ restore: false, noFocus: true }); });
    root.addEventListener('ntbe:item-deleted', function (ev) {
      if (cur && ev.detail && ev.detail.itemId === cur.itemId) { closePanel({ restore: false, noFocus: true }); }
    });
  }
  use(panelModule);

  // ---- 3.6／3.7 共用小工具 ----
  function fmt(t) {
    var a = Array.prototype.slice.call(arguments, 1);
    var i = 0;
    return String(t).replace(/%s/g, function () { return a[i++] === undefined ? '' : String(a[i - 1]); });
  }
  function msgOf(root, name, dflt) { return root.getAttribute('data-msg-' + name) || dflt || ''; }
  function fmtSize(b) {
    if (!b) { return ''; }
    return b >= 1048576 ? (Math.round(b / 104857.6) / 10) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB';
  }
  function addRow(list, text, cls) {
    var li = list.ownerDocument.createElement('li');
    li.className = cls || '';
    li.textContent = text;
    list.appendChild(li);
    return li;
  }
  function setRow(li, text, cls) { li.textContent = text; li.className = cls || ''; }
  // 失敗原因：先用錯誤碼對應的 data-msg-err-*（與編輯面板同一組），沒有就用伺服器訊息
  function failReason(editor, res) {
    var root = editor.root;
    var errs = res && res.errors;
    if (errs && errs.length) {
      var t = msgOf(root, 'err-' + String(errs[0]).replace(/_/g, '-'), '');
      if (t) { return t.replace('%s', fmtSize(editor.uploadLimit)); }
    }
    return editor.errMessage(res, msgOf(root, 'error', 'Error'));
  }
  function isFatalRes(res) {
    var errs = res && res.errors;
    return !!(errs && errs.indexOf && (errs.indexOf('token') >= 0 || errs.indexOf('no_permission') >= 0));
  }
  // 全部做完後換成最新預覽：目前頁籤直接取 preview；別的頁籤則切過去
  function reloadPreview(editor, tabId) {
    if (tabId && tabId !== editor.state.tabId) { return editor.selectTab(tabId); }
    return editor.request({ op: 'preview', tab_id: tabId }).then(function (res) {
      if (res && res.ok === true && res.data && typeof res.data.html === 'string') { editor.setPreview(res.data.html); }
      return res;
    }, function () { return null; });
  }

  // 3.6 批次貼網址：links_parse 分類 -> 對 ok 的逐筆（前一筆完成才送下一筆）link_add -> 逐行更新狀態 -> 重載預覽並提示
  function batchModule(editor) {
    var root = editor.root;
    var form = qs(root, '#ntbe-batch-form');
    var ta = qs(root, '#ntbe-batch-text');
    var box = qs(root, '#ntbe-batch');
    var openBtn = qs(root, '#ntbe-batch-open');
    var closeBtn = qs(root, '#ntbe-batch-close');
    var go = qs(root, '#ntbe-batch-go');
    var list = qs(root, '#ntbe-batch-results');
    if (!form || !ta || !list) { return; }
    var STATUS_MSG = {
      invalid: 'batch-invalid', duplicate_input: 'batch-dup-input',
      duplicate_existing: 'batch-dup-existing', over_limit: 'batch-over-limit',
      title_too_long: 'batch-title-long'
    };
    var running = false;
    var styleSel = qs(root, '#ntbe-batch-style');
    var colorSel = qs(root, '#ntbe-batch-color');
    function usesColor(style) { return style === 'button' || style === 'tile'; }
    function syncColor() { if (styleSel && colorSel) { colorSel.disabled = !usesColor(styleSel.value); } }
    if (styleSel) { styleSel.addEventListener('change', syncColor); }
    syncColor();
    // 色票從 color select 的 option 讀（排除 random）
    function palette() {
      var out = [];
      if (colorSel) {
        for (var i = 0; i < colorSel.options.length; i++) {
          if (colorSel.options[i].value !== 'random') { out.push(colorSel.options[i].value); }
        }
      }
      return out;
    }

    function setOpen(on) {
      if (box) { box.hidden = !on; }
      if (openBtn) { openBtn.setAttribute('aria-expanded', on ? 'true' : 'false'); }
      if (on) { ta.focus(); } else if (openBtn) { openBtn.focus(); }
    }
    if (openBtn) { openBtn.addEventListener('click', function () { setOpen(box ? box.hidden : true); }); }
    if (closeBtn) { closeBtn.addEventListener('click', function () { setOpen(false); }); }

    // 回 Promise：{ created, skipped } 或 null（沒有開始）
    editor.batchCreate = function (text) {
      if (running) { return Promise.resolve(null); }
      var tabId = editor.state.tabId;
      if (!tabId) { editor.notify('error', msgOf(root, 'batch-no-tab')); return Promise.resolve(null); }
      if (!String(text || '').trim()) { editor.notify('error', msgOf(root, 'batch-empty')); return Promise.resolve(null); }
      if (editor.isHtmlTab(tabId)) { editor.notify('error', editor.errMessage({ errors: ['tab_is_html'] })); return Promise.resolve(null); }
      running = true;
      if (go) { go.disabled = true; }
      list.innerHTML = '';
      function done(r) { running = false; if (go) { go.disabled = false; } return r; }
      return editor.request({ op: 'links_parse', tab_id: tabId, text: String(text) }).then(function (res) {
        if (!res || res.ok !== true || !res.data || !Array.isArray(res.data.rows)) {
          if (!isFatalRes(res)) { editor.notify('error', editor.errMessage(res, msgOf(root, 'error', 'Error'))); }
          return done(null);
        }
        var created = 0;
        var skipped = 0;
        var queue = [];
        var style = styleSel ? styleSel.value : 'button';
        var colorPick = colorSel ? colorSel.value : 'random';
        var colors = palette();
        var prevColor = '';
        res.data.rows.forEach(function (r) {
          var label = r.url || String(r.line === undefined ? '' : r.line);
          if (r.status === 'ok') {
            var title = r.title ? String(r.title) : '';
            var color = '';
            if (usesColor(style)) {
              if (colorPick !== 'random') { color = colorPick; } else {
                var pool = colors.filter(function (c) { return c !== prevColor; });
                if (!pool.length) { pool = colors; }
                color = pool.length ? pool[Math.floor(Math.random() * pool.length)] : '';
              }
              prevColor = color;
            }
            var lbl = title ? title + ' ' + r.url : r.url;
            queue.push({ url: r.url, title: title, style: style, color: color, label: lbl, li: addRow(list, lbl + ' — ' + msgOf(root, 'batch-waiting'), '') });
          } else {
            skipped++;
            addRow(list, label + ' — ' + msgOf(root, STATUS_MSG[r.status] || 'error'), 'is-skip');
          }
        });
        function failRest(from) {
          for (var k = from; k < queue.length; k++) {
            skipped++;
            setRow(queue[k].li, queue[k].label + ' — ' + fmt(msgOf(root, 'batch-failed'), msgOf(root, 'conn-fail')), 'is-fail');
          }
        }
        function next(i) {
          if (i >= queue.length) { return Promise.resolve(true); }
          var q = queue[i];
          setRow(q.li, q.label + ' — ' + msgOf(root, 'batch-running'), '');
          return editor.request({ op: 'link_add', tab_id: tabId, url: q.url, title: q.title, display_style: q.style, color: q.color }).then(function (r) {
            if (r && r.ok === true && r.data) {
              created++;
              if (r.data.thumb === 'waiting' && editor.watchThumb) { editor.watchThumb(tabId, r.data.item_id); }
              setRow(q.li, q.label + ' — ' + (r.data.thumb === 'capture_failed' ? msgOf(root, 'batch-created-no-thumb') : msgOf(root, 'batch-created')), 'is-ok');
            } else {
              skipped++;
              setRow(q.li, q.label + ' — ' + fmt(msgOf(root, 'batch-failed'), failReason(editor, r)), 'is-fail');
            }
            return next(i + 1);
          }, function () { failRest(i); return false; }); // 收不到回應：後面的不送，提示已由請求佇列顯示
        }
        return next(0).then(function (finished) {
          if (!finished) { return done({ created: created, skipped: skipped }); }
          return reloadPreview(editor, tabId).then(function () {
            editor.notify('success', fmt(msgOf(root, 'add-summary'), created, skipped));
            ta.value = '';
            return done({ created: created, skipped: skipped });
          });
        });
      }, function () { return done(null); });
    };

    form.addEventListener('submit', function (ev) {
      ev.preventDefault();
      editor.batchCreate(ta.value);
    });
  }
  use(batchModule);

  // 3.7 拖檔上傳：檔案拖到預覽區（目前頁籤）或左側頁籤（該頁籤）；只處理 dataTransfer.types 含 Files 的拖曳，
  // 不碰 SortableJS 的排序拖曳。一次最多 UPLOAD_MAX 個，超過或超過 data-upload-limit 的不送出；其餘逐檔以 FormData 送 file_add
  var UPLOAD_MAX = 10;
  function uploadModule(editor) {
    var root = editor.root;
    var previewArea = qs(root, '#ntbe-preview-area');
    var tabList = qs(root, '#ntbe-tablist');
    var hint = qs(root, '#ntbe-drop-hint');
    var list = qs(root, '#ntbe-upload-results');
    if (!previewArea || !list) { return; }
    var marked = null;
    var running = false;

    function hasFiles(dt) {
      var t = dt && dt.types;
      if (!t) { return false; }
      return typeof t.contains === 'function' ? t.contains('Files') : Array.prototype.indexOf.call(t, 'Files') >= 0;
    }
    function targetOf(ev) {
      var el = ev.target;
      if (!el || !el.closest) { return null; }
      var li = el.closest('.ntbe-tab');
      if (li && tabList && tabList.contains(li)) { return { el: li, tabId: parseInt(li.getAttribute('data-tab-id'), 10) || 0 }; }
      if (previewArea === el || previewArea.contains(el)) { return { el: previewArea, tabId: editor.state.tabId }; }
      return null;
    }
    function clearMark() {
      if (marked) { marked.classList.remove('ntbe-drop-target'); marked = null; }
      if (hint) { hint.hidden = true; }
    }
    function mark(t) {
      if (marked !== t.el) { clearMark(); marked = t.el; marked.classList.add('ntbe-drop-target'); }
      if (hint) { hint.hidden = false; }
    }

    // files：File 陣列；回 Promise：{ created, skipped } 或 null（沒有開始）
    editor.uploadFiles = function (files, tabId) {
      files = Array.prototype.slice.call(files || []);
      tabId = parseInt(tabId, 10) || 0;
      if (!files.length || running) { return Promise.resolve(null); }
      if (!tabId) { editor.notify('error', msgOf(root, 'batch-no-tab')); return Promise.resolve(null); }
      if (editor.isHtmlTab(tabId)) { editor.notify('error', msgOf(root, 'html-no-file', 'HTML')); return Promise.resolve(null); }
      running = true;
      list.innerHTML = '';
      var created = 0;
      var skipped = 0;
      var queue = [];
      files.forEach(function (f, i) {
        if (i >= UPLOAD_MAX) {
          skipped++;
          addRow(list, f.name + ' — ' + fmt(msgOf(root, 'upload-skipped'), UPLOAD_MAX), 'is-skip');
        } else if (editor.uploadLimit > 0 && f.size > editor.uploadLimit) {
          skipped++;
          addRow(list, f.name + ' — ' + fmt(msgOf(root, 'upload-too-big'), fmtSize(editor.uploadLimit)), 'is-skip');
        } else {
          queue.push({ file: f, li: addRow(list, f.name + ' — ' + msgOf(root, 'batch-waiting'), '') });
        }
      });
      function failRest(from) {
        for (var k = from; k < queue.length; k++) {
          skipped++;
          setRow(queue[k].li, queue[k].file.name + ' — ' + fmt(msgOf(root, 'batch-failed'), msgOf(root, 'conn-fail')), 'is-fail');
        }
      }
      function next(i) {
        if (i >= queue.length) { return Promise.resolve(true); }
        var q = queue[i];
        setRow(q.li, q.file.name + ' — ' + msgOf(root, 'upload-running'), '');
        var fd = new root.ownerDocument.defaultView.FormData();
        fd.append('op', 'file_add');
        fd.append('tab_id', String(tabId));
        fd.append('file', q.file);
        return editor.request(fd).then(function (r) {
          if (r && r.ok === true && r.data) {
            created++;
            setRow(q.li, q.file.name + ' — ' + msgOf(root, 'upload-done'), 'is-ok');
          } else {
            skipped++;
            setRow(q.li, q.file.name + ' — ' + fmt(msgOf(root, 'batch-failed'), failReason(editor, r)), 'is-fail');
          }
          return next(i + 1);
        }, function () { failRest(i); return false; });
      }
      return next(0).then(function (finished) {
        running = false;
        if (!finished) { return { created: created, skipped: skipped }; }
        return reloadPreview(editor, tabId).then(function () {
          editor.notify('success', fmt(msgOf(root, 'add-summary'), created, skipped));
          return { created: created, skipped: skipped };
        });
      });
    };

    function onDrag(ev) {
      if (!hasFiles(ev.dataTransfer)) { return; }
      var t = targetOf(ev);
      if (!t) { clearMark(); return; }
      ev.preventDefault(); // 允許放開
      try { ev.dataTransfer.dropEffect = 'copy'; } catch (ex) { /* 唯讀時忽略 */ }
      mark(t);
    }
    root.addEventListener('dragenter', onDrag);
    root.addEventListener('dragover', onDrag);
    root.addEventListener('dragleave', function (ev) {
      if (!marked) { return; }
      var to = ev.relatedTarget;
      if (!to || !marked.contains(to)) { clearMark(); }
    });
    root.addEventListener('dragend', clearMark);
    root.addEventListener('drop', function (ev) {
      if (!hasFiles(ev.dataTransfer)) { return; }
      var t = targetOf(ev);
      clearMark();
      if (!t) { return; } // 不在預覽區或頁籤上：交給原生行為（例如面板內的檔案欄位）
      ev.preventDefault();
      editor.uploadFiles(ev.dataTransfer.files, t.tabId);
    });
  }
  use(uploadModule);

  // 3.8 截圖補抓：批次建立或儲存後截圖服務多半回「產生中」，管理者不用重新整理就能陸續看到截圖。
  var THUMB_RETRY_MS = 12000;
  var THUMB_RETRY_MAX = 5;
  function thumbRetryModule(editor) {
    var win = editor.root.ownerDocument.defaultView || global;
    var watch = {};     // tabId -> { itemId: 已送出次數 }
    var timer = null;   // 全域只有一個計時器
    var busy = false;   // 一輪請求進行中時不另排計時器
    function pendingTabs() {
      return Object.keys(watch).filter(function (t) { return Object.keys(watch[t]).length > 0; });
    }
    function schedule() {
      if (timer !== null || busy || !pendingTabs().length) { return; }
      timer = win.setTimeout(round, THUMB_RETRY_MS);
    }
    // 伺服器 thumb_retry 一次最多收 10 個 id（批次建立最多 20 筆），所以每 10 個一組依序送出
    var THUMB_RETRY_CHUNK = 10;
    function sendTab(tabKey) {
      var ids = Object.keys(watch[tabKey] || {});
      var chain = Promise.resolve();
      for (var i = 0; i < ids.length; i += THUMB_RETRY_CHUNK) {
        (function (chunk) {
          chain = chain.then(function () { return watch[tabKey] ? sendChunk(tabKey, chunk) : null; });
        })(ids.slice(i, i + THUMB_RETRY_CHUNK));
      }
      return chain;
    }
    function sendChunk(tabKey, ids) {
      ids.forEach(function (id) { watch[tabKey][id]++; });
      return editor.request({ op: 'thumb_retry', tab_id: tabKey, 'item_ids[]': ids }).then(function (res) {
        var w = watch[tabKey] || {};
        if (res && res.ok === true && res.data) {
          var results = res.data.results || {};
          var captured = false;
          ids.forEach(function (id) {
            var st = results[id];
            // captured、gave_up 或伺服器已不處理（不在回應裡：已刪除、已不在等待）都不再追蹤
            if (st !== 'waiting') { delete w[id]; }
            if (st === 'captured') { captured = true; }
          });
          if (captured && parseInt(tabKey, 10) === editor.state.tabId && typeof res.data.html === 'string') {
            // 編輯面板開著時預覽可能是草稿：不蓋掉，只記待更新，面板關閉時再取回
            if (editor.isPanelOpen && editor.isPanelOpen()) { editor.previewStale = true; } else { editor.setPreview(res.data.html); }
          }
        }
        ids.forEach(function (id) { if (w[id] !== undefined && w[id] >= THUMB_RETRY_MAX) { delete w[id]; } });
      }, function () { delete watch[tabKey]; }); // 收不到回應：提示已由請求佇列顯示，不再追蹤
    }
    function round() {
      timer = null;
      busy = true;
      var tabs = pendingTabs();
      var chain = Promise.resolve();
      tabs.forEach(function (t) { chain = chain.then(function () { return sendTab(t); }); });
      chain.then(function () { busy = false; schedule(); }, function () { busy = false; schedule(); });
    }
    editor.watchThumb = function (tabId, itemId) {
      tabId = parseInt(tabId, 10) || 0;
      itemId = parseInt(itemId, 10) || 0;
      if (!tabId || !itemId) { return; }
      var w = watch[tabId] || (watch[tabId] = {});
      if (w[itemId] === undefined) { w[itemId] = 0; }
      schedule();
    };
  }
  use(thumbRetryModule);

  // ---------- 4. 對外物件與自動啟動 ----------
  function init(root, opts) {
    var ed = create(root, opts);
    instances.push(ed);
    modules.forEach(function (fn) { fn(ed); });
    return ed;
  }

  var api = { create: init, use: use, instances: instances, version: '1.6.0' };
  global.NkfishTabEditor = api;

  function auto() {
    if (global.NKFISH_TAB_EDITOR_NO_AUTO) { return; }
    var root = global.document && global.document.getElementById('ntbe-root');
    if (root && !root.getAttribute('data-ntbe-ready')) {
      root.setAttribute('data-ntbe-ready', '1');
      api.editor = init(root);
    }
  }
  if (global.document) {
    if (global.document.readyState === 'loading') {
      global.document.addEventListener('DOMContentLoaded', auto);
    } else {
      auto();
    }
  }
})(typeof window !== 'undefined' ? window : this);
