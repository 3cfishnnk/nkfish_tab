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
          editor.notify('error', data.message || msg.error, { refresh: true });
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

    editor.setPreview = function (html) {
      if (!previewArea) { return; }
      previewArea.innerHTML = html;
      fire('ntbe:preview-updated', { tabId: editor.state.tabId });
    };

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
          editor.notify('error', (res && res.message) || msg.error);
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
          editor.notify('error', (res && res.message) || msg.error);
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
              editor.notify('error', (res && res.message) || msg.error); // token／權限錯誤已由請求佇列提示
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
  // 範圍：頁籤列為單一清單；預覽的項目依樣式分成多個群組容器（.ntb-items／.ntb-tiles／.ntb-grid），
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
        if (!fatalErr) { editor.notify('error', (res && res.message) || errMsg, { refresh: mismatch }); } // token／權限錯誤已由請求佇列提示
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
        qsa(previewArea, '.ntb-items, .ntb-tiles, .ntb-grid').forEach(function (grp) {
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

  // ---------- 4. 對外物件與自動啟動 ----------
  function init(root, opts) {
    var ed = create(root, opts);
    instances.push(ed);
    modules.forEach(function (fn) { fn(ed); });
    return ed;
  }

  var api = { create: init, use: use, instances: instances, version: '1.3.0' };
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
