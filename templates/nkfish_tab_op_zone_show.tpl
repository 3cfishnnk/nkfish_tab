
<{* 專區頁。變數：zone（zone_id, title, description, has_pass）、can_view、tabs（tab_id, title, locked, error, token_html, items[]）、active_tab（網址指定且有效的 tab_id，0 = 未指定）、standalone（1 = 獨立頁面：不顯示回列表按鈕、密碼表單 return_to=page） *}>
<div class="ntb-zone-head">
    <h2 class="ntb-zone-h"><{$zone.title|escape}><{if $zone.has_pass}> <span class="ntb-lock"><span aria-hidden="true">&#128274;</span> <{$smarty.const._MD_NKFISH_TAB_NEED_PASS}></span><{/if}></h2>
    <{if $zone.description}><p class="ntb-muted"><{$zone.description|escape|nl2br}></p><{/if}>
</div>

<{if $can_view}>
    <{if $tabs}>
    <div class="ntb-tabs<{if $zone.tab_style|default:'folder' != 'folder'}> ntb-tabstyle-<{$zone.tab_style|escape}><{/if}><{if $zone.tab_color|default:'' != ''}> ntb-tabcolor-<{$zone.tab_color|escape}><{/if}>" id="ntb-zone" data-storage-key="nkfish_tab_zone_<{$zone.zone_id}>" data-active-tab="<{$active_tab|default:0}>" data-hit-api="<{$like_api|default:''|escape}>"<{if $like_api|default:''}> data-like-api="<{$like_api|escape}>" data-like-token="<{$like_token|default:''|escape}>" data-like-label="<{$smarty.const._MD_NKFISH_TAB_LIKE_LABEL|escape}>" data-unlike-label="<{$smarty.const._MD_NKFISH_TAB_UNLIKE_LABEL|escape}>" data-like-fail="<{$smarty.const._MD_NKFISH_TAB_LIKE_FAIL|escape}>"<{/if}>>
        <div class="ntb-tabbar" role="tablist" aria-label="<{$zone.title|escape}>">
            <{foreach from=$tabs item=t}>
                <button type="button" class="ntb-tab-btn" role="tab" id="ntb-tab-<{$t.tab_id}>" aria-controls="ntb-panel-<{$t.tab_id}>" aria-selected="false" data-tab="<{$t.tab_id}>"><{$t.title|escape}><{if $t.locked}> <span class="ntb-lock" title="<{$smarty.const._MD_NKFISH_TAB_NEED_PASS}>"><span aria-hidden="true">&#128274;</span><span class="ntb-sr-only"><{$smarty.const._MD_NKFISH_TAB_NEED_PASS_SR}></span></span><{/if}></button>
            <{/foreach}>
        </div>
        <{foreach from=$tabs item=t}>
        <div class="ntb-tabpanel" role="tabpanel" id="ntb-panel-<{$t.tab_id}>" aria-labelledby="ntb-tab-<{$t.tab_id}>" data-panel="<{$t.tab_id}>">
            <h3 class="ntb-panel-title"><{$t.title|escape}></h3>
            <{if $t.locked}>
                <form class="ntb-pass-form ntb-tab-pass-form" action="index.php" method="post">
                    <{if $t.error}><div class="alert alert-danger" role="alert"><{$t.error|escape}></div><{/if}>
                    <p><label for="ntb-tab-passcode-<{$t.tab_id}>"><{$smarty.const._MD_NKFISH_TAB_TAB_PASS_LABEL|replace:'%s':$t.title|escape}></label></p>
                    <p class="ntb-pass-field"><input type="password" id="ntb-tab-passcode-<{$t.tab_id}>" name="passcode" class="form-control" autocomplete="current-password" required><button type="button" class="ntb-eye" hidden aria-pressed="false" aria-controls="ntb-tab-passcode-<{$t.tab_id}>" aria-label="<{$smarty.const._MD_NKFISH_TAB_PASS_SHOW|escape}>" data-show-label="<{$smarty.const._MD_NKFISH_TAB_PASS_SHOW|escape}>" data-hide-label="<{$smarty.const._MD_NKFISH_TAB_PASS_HIDE|escape}>"><svg class="ntb-eye-on" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3" fill="none" stroke="currentColor" stroke-width="2"/></svg><svg class="ntb-eye-off" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3" fill="none" stroke="currentColor" stroke-width="2"/><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" d="M3 3l18 18"/></svg></button></p>
                    <input type="hidden" name="op" value="tab_pass">
                    <input type="hidden" name="zone_id" value="<{$zone.zone_id}>">
                    <input type="hidden" name="tab_id" value="<{$t.tab_id}>">
                    <input type="hidden" name="return_to" value="<{if $standalone|default:0}>page<{else}>zone<{/if}>">
                    <{$t.token_html}>
                    <button type="submit" class="ntb-btn ntb-btn-primary"><{$smarty.const._MD_NKFISH_TAB_PASS_SUBMIT}></button>
                </form>
            <{elseif $t.content_type|default:'items' == 'html'}>
                <{if $t.html != ''}>
                    <div class="ntb-html"><{$t.html}></div>
                <{else}>
                    <p class="ntb-muted"><{$smarty.const._MD_NKFISH_TAB_HTML_EMPTY}></p>
                <{/if}>
            <{elseif $t.groups}>
                <{include file="db:nkfish_tab_op_zone_groups.tpl" groups=$t.groups columns=$t.columns}>
            <{else}>
                <p class="ntb-muted ntb-tab-empty"><{$smarty.const._MD_NKFISH_TAB_TAB_EMPTY}></p>
            <{/if}>
        </div>
        <{/foreach}>
    </div>
    <script>
    (function () {
      var root = document.getElementById('ntb-zone');
      if (!root) { return; }
      var KEY = root.getAttribute('data-storage-key');
      var btns = root.querySelectorAll('.ntb-tab-btn');
      var panels = root.querySelectorAll('.ntb-tabpanel');
      if (!btns.length) { return; }
      var tabs = [];
      for (var i = 0; i < btns.length; i++) { tabs.push(btns[i].getAttribute('data-tab')); }
      function show(name) {
        for (var i = 0; i < btns.length; i++) {
          var on = btns[i].getAttribute('data-tab') === name;
          btns[i].classList.toggle('is-active', on);
          btns[i].setAttribute('aria-selected', on ? 'true' : 'false');
          btns[i].setAttribute('tabindex', on ? '0' : '-1');
        }
        for (var j = 0; j < panels.length; j++) {
          panels[j].classList.toggle('is-active', panels[j].getAttribute('data-panel') === name);
        }
      }
      var saved = null;
      try { saved = window.localStorage.getItem(KEY); } catch (e) { saved = null; }
      root.classList.add('ntb-js');
      var wanted = root.getAttribute('data-active-tab');
      // 優先順序：網址指定的頁籤 > 瀏覽器記住的頁籤 > 第一個
      show(wanted && tabs.indexOf(wanted) !== -1 ? wanted : (saved && tabs.indexOf(saved) !== -1 ? saved : tabs[0]));
      function activate(name) {
        var cur = root.querySelector('.ntb-tab-btn.is-active');
        var changed = !cur || cur.getAttribute('data-tab') !== name;
        show(name);
        // 使用者切換頁籤才通知 js/front.js 記一次（載入時自動顯示的頁籤不走這裡）
        if (changed && typeof window.CustomEvent === 'function') {
          root.dispatchEvent(new window.CustomEvent('ntb:tabchange', { bubbles: true, detail: { tab: name } }));
        }
        try { window.localStorage.setItem(KEY, name); } catch (e) { /* 無法記住就算了 */ }
      }
      for (var k = 0; k < btns.length; k++) {
        btns[k].addEventListener('click', function () { activate(this.getAttribute('data-tab')); });
        btns[k].addEventListener('keydown', function (ev) {
          var idx = tabs.indexOf(this.getAttribute('data-tab'));
          var to = -1;
          if (ev.key === 'ArrowRight' || ev.key === 'ArrowDown') { to = (idx + 1) % btns.length; }
          else if (ev.key === 'ArrowLeft' || ev.key === 'ArrowUp') { to = (idx - 1 + btns.length) % btns.length; }
          else if (ev.key === 'Home') { to = 0; }
          else if (ev.key === 'End') { to = btns.length - 1; }
          if (to < 0) { return; }
          ev.preventDefault();
          activate(tabs[to]);
          btns[to].focus();
        });
      }
    })();
    </script>
    <{else}>
        <div class="alert alert-info"><{$smarty.const._MD_NKFISH_TAB_NO_TABS}></div>
    <{/if}>
<{else}>
    <form class="ntb-pass-form" action="index.php" method="post">
        <{if $gate_error}><div class="alert alert-danger" role="alert"><{$gate_error|escape}></div><{/if}>
        <p><label for="ntb-passcode"><{$smarty.const._MD_NKFISH_TAB_PASS_LABEL}></label></p>
        <p class="ntb-pass-field"><input type="password" id="ntb-passcode" name="passcode" class="form-control" autocomplete="current-password" required><button type="button" class="ntb-eye" hidden aria-pressed="false" aria-controls="ntb-passcode" aria-label="<{$smarty.const._MD_NKFISH_TAB_PASS_SHOW|escape}>" data-show-label="<{$smarty.const._MD_NKFISH_TAB_PASS_SHOW|escape}>" data-hide-label="<{$smarty.const._MD_NKFISH_TAB_PASS_HIDE|escape}>"><svg class="ntb-eye-on" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3" fill="none" stroke="currentColor" stroke-width="2"/></svg><svg class="ntb-eye-off" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3" fill="none" stroke="currentColor" stroke-width="2"/><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" d="M3 3l18 18"/></svg></button></p>
        <input type="hidden" name="op" value="zone_pass">
        <input type="hidden" name="zone_id" value="<{$zone.zone_id}>">
        <input type="hidden" name="return_to" value="<{if $standalone|default:0}>page<{else}>zone<{/if}>">
        <{$token_html}>
        <button type="submit" class="ntb-btn ntb-btn-primary"><{$smarty.const._MD_NKFISH_TAB_PASS_SUBMIT}></button>
    </form>
<{/if}>
