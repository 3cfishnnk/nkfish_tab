/*
 * 前臺專區頁（標準頁與獨立頁共用）：卡片項目的愛心按鈕。
 * 事件委派處理 .ntb-like 點擊，以背景 POST 呼叫 api.php（op=like）；
 * 請求網址、token 與提示文字都從 #ntb-zone 的 data 屬性讀，不寫死任何語系文字。
 * 另外負責點擊通知：頁籤切換（接 ntb:tabchange 事件）與連結項目（data-hit-item 的 click／auxclick），
 * 以 sendBeacon 送 api.php（op=hit），不可用時改 fetch keepalive。
 * 純 ES5，不依賴框架。後台編排預覽的愛心帶 disabled，這裡一律忽略。
 */
(function () {
  'use strict';

  var NOTICE_MS = 3000;

  function findRoot(btn) {
    var el = btn;
    while (el && el.nodeType === 1) {
      if (el.getAttribute('data-like-api')) { return el; }
      el = el.parentNode;
    }
    return null;
  }

  function labelFor(root, liked, count) {
    var tpl = root.getAttribute(liked ? 'data-unlike-label' : 'data-like-label') || '';
    return tpl.replace('%d', String(count));
  }

  function showFail(btn, root) {
    var foot = btn.parentNode;
    var note = btn.nextSibling && btn.nextSibling.className === 'ntb-like-notice' ? btn.nextSibling : null;
    if (!note) {
      note = document.createElement('span');
      note.className = 'ntb-like-notice';
      note.setAttribute('role', 'alert');
      foot.appendChild(note);
    }
    note.textContent = root.getAttribute('data-like-fail') || '';
    if (btn.ntbNoticeTimer) { window.clearTimeout(btn.ntbNoticeTimer); }
    btn.ntbNoticeTimer = window.setTimeout(function () {
      if (note.parentNode) { note.parentNode.removeChild(note); }
      btn.ntbNoticeTimer = 0;
    }, NOTICE_MS);
  }

  function apply(btn, root, liked, count) {
    btn.setAttribute('aria-pressed', liked ? 'true' : 'false');
    btn.setAttribute('aria-label', labelFor(root, liked, count));
    if (liked) { btn.classList.add('is-liked'); } else { btn.classList.remove('is-liked'); }
    var num = btn.querySelector('.ntb-like-count');
    if (num) { num.textContent = String(count); }
  }

  function done(btn) {
    btn.ntbBusy = false;
    btn.classList.remove('is-busy');
    btn.removeAttribute('aria-busy');
  }

  function onClick(ev) {
    var t = ev.target;
    var btn = t && t.closest ? t.closest('.ntb-like') : null;
    if (!btn || btn.disabled) { return; }
    ev.preventDefault();
    if (btn.ntbBusy) { return; }
    var root = findRoot(btn);
    if (!root || typeof window.fetch !== 'function') { return; }
    btn.ntbBusy = true;
    btn.classList.add('is-busy');
    btn.setAttribute('aria-busy', 'true');
    var body = 'op=like&item_id=' + encodeURIComponent(btn.getAttribute('data-item-id') || '') +
      '&token=' + encodeURIComponent(root.getAttribute('data-like-token') || '');
    window.fetch(root.getAttribute('data-like-api'), {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body
    }).then(function (res) {
      return res.json();
    }).then(function (data) {
      if (data && data.ok === true) {
        apply(btn, root, !!data.liked, parseInt(data.count, 10) || 0);
      } else {
        showFail(btn, root);
      }
      done(btn);
    }, function () {
      showFail(btn, root);
      done(btn);
    });
  }

  document.addEventListener('click', onClick);

  /* 點擊通知（頁籤切換、連結項目）：背景送出，不改連結、不阻擋導向，失敗一律吞掉 */
  function hitApi() {
    var root = document.getElementById('ntb-zone');
    return root ? (root.getAttribute('data-hit-api') || '') : '';
  }

  function sendHit(kind, id) {
    var api = hitApi();
    if (!api || !id) { return; }
    try {
      var body = 'op=hit&kind=' + encodeURIComponent(kind) + '&target_id=' + encodeURIComponent(id);
      if (navigator.sendBeacon) {
        var data = new window.URLSearchParams(body);
        if (navigator.sendBeacon(api, data)) { return; }
      }
      if (typeof window.fetch === 'function') {
        var p = window.fetch(api, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: body,
          keepalive: true
        });
        if (p && p.catch) { p.catch(function () { /* 通知失敗不影響使用者 */ }); }
      }
    } catch (e) { /* 通知失敗不影響使用者 */ }
  }

  function hitItemOf(ev) {
    var t = ev.target;
    var a = t && t.closest ? t.closest('[data-hit-item]') : null;
    return a ? a.getAttribute('data-hit-item') : '';
  }

  document.addEventListener('ntb:tabchange', function (ev) {
    sendHit('tab', ev.detail && ev.detail.tab);
  });
  document.addEventListener('click', function (ev) {
    if (ev.button === 0 || ev.button === undefined) { sendHit('item', hitItemOf(ev)); }
  });
  document.addEventListener('auxclick', function (ev) {
    if (ev.button === 1) { sendHit('item', hitItemOf(ev)); }
  });

  /* 通關密碼欄的眼睛按鈕：切換 password / text。按鈕預設 hidden，有 JS 才顯示（逐步增強）。 */
  function showEyes() {
    var eyes = document.querySelectorAll('.ntb-eye');
    for (var i = 0; i < eyes.length; i++) { eyes[i].hidden = false; }
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', showEyes);
  } else {
    showEyes();
  }
  document.addEventListener('click', function (ev) {
    var t = ev.target;
    var btn = t && t.closest ? t.closest('.ntb-eye') : null;
    if (!btn) { return; }
    ev.preventDefault();
    var input = document.getElementById(btn.getAttribute('aria-controls'));
    if (!input) { return; }
    var show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.setAttribute('aria-pressed', show ? 'true' : 'false');
    btn.setAttribute('aria-label', btn.getAttribute(show ? 'data-hide-label' : 'data-show-label') || '');
    btn.classList.toggle('is-on', show);
  });
})();
