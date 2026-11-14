/*
 * 前臺專區頁（標準頁與獨立頁共用）：卡片項目的愛心按鈕。
 * 事件委派處理 .ntb-like 點擊，以背景 POST 呼叫 api.php（op=like）；
 * 請求網址、token 與提示文字都從 #ntb-zone 的 data 屬性讀，不寫死任何語系文字。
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
})();
