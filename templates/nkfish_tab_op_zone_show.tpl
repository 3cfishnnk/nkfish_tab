<{* 類型圖示（內嵌 SVG，裝飾用故 aria-hidden）：link／pdf／word／excel／ppt／image／archive／其他 *}>
<{function name=ntbicon kind=''}><svg class="ntb-icon" viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><{if $kind == 'link'}><path d="M10 14a4.5 4.5 0 0 0 6.4 0l3-3a4.5 4.5 0 0 0-6.4-6.4l-1 1M14 10a4.5 4.5 0 0 0-6.4 0l-3 3a4.5 4.5 0 0 0 6.4 6.4l1-1"/><{else}><path d="M14 2H6.5A1.5 1.5 0 0 0 5 3.5v17A1.5 1.5 0 0 0 6.5 22h11a1.5 1.5 0 0 0 1.5-1.5V7zM14 2v5h5"/><{if $kind == 'pdf'}><path d="M8 17c2-1 3-4 3.5-7 .5 3 2 5 4.5 5.500"/><{elseif $kind == 'word'}><path d="M8 12l1.500 5 2.500-5 2.500 5 1.500-5"/><{elseif $kind == 'excel'}><path d="M8 11l6 7M14 11l-6 7"/><{elseif $kind == 'ppt'}><path d="M9 18v-7h3.500a2 2 0 0 1 0 4H9"/><{elseif $kind == 'image'}><path d="M8 18l3-4 2 2.500 2-3 2 4.5z"/><{elseif $kind == 'archive'}><path d="M11 9v2M13 11v2M11 13v2M13 15v3"/><{else}><path d="M8 13h8M8 17h5"/><{/if}><{/if}></svg><{/function}>
<{* 專區頁。變數：zone（zone_id, title, description, has_pass）、can_view、tabs（tab_id, title, locked, error, token_html, items[]）、active_tab（網址指定且有效的 tab_id，0 = 未指定）、standalone（1 = 獨立頁面：不顯示回列表按鈕、密碼表單 return_to=page） *}>
<div class="ntb-zone-head">
    <h2 class="ntb-zone-h"><{$zone.title|escape}><{if $zone.has_pass}> <span class="ntb-lock"><span aria-hidden="true">&#128274;</span> <{$smarty.const._MD_NKFISH_TAB_NEED_PASS}></span><{/if}></h2>
    <{if $zone.description}><p class="ntb-muted"><{$zone.description|escape|nl2br}></p><{/if}>
    <{if !$standalone|default:0}><a href="index.php" class="ntb-btn ntb-btn-secondary"><{$smarty.const._MD_NKFISH_TAB_BACK_TO_LIST}></a><{/if}>
</div>

<{if $can_view}>
    <{if $tabs}>
    <div class="ntb-tabs" id="ntb-zone" data-storage-key="nkfish_tab_zone_<{$zone.zone_id}>" data-active-tab="<{$active_tab|default:0}>">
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
                    <p><input type="password" id="ntb-tab-passcode-<{$t.tab_id}>" name="passcode" class="form-control" autocomplete="current-password" required></p>
                    <input type="hidden" name="op" value="tab_pass">
                    <input type="hidden" name="zone_id" value="<{$zone.zone_id}>">
                    <input type="hidden" name="tab_id" value="<{$t.tab_id}>">
                    <input type="hidden" name="return_to" value="<{if $standalone|default:0}>page<{else}>zone<{/if}>">
                    <{$t.token_html}>
                    <button type="submit" class="ntb-btn ntb-btn-primary"><{$smarty.const._MD_NKFISH_TAB_PASS_SUBMIT}></button>
                </form>
            <{elseif $t.groups}>
                <{foreach from=$t.groups item=g}>
                <{if $g.style == 'text'}>
                <ul class="ntb-items">
                    <{foreach from=$g.items item=i}>
                        <li class="ntb-item ntb-item-<{$i.type|escape}>">
                            <{if $i.type == 'file'}>
                                <a class="ntb-item-link" href="<{$i.download_url|escape}>"><{$i.title|escape}></a>
                                <span class="ntb-file-meta"><{$i.orig_name|escape}>（<{$i.size_label|escape}>）</span>
                            <{elseif $i.url}>
                                <a class="ntb-item-link" href="<{$i.url|escape}>"<{if $i.new_window}> target="_blank" rel="noopener noreferrer"<{/if}>><{$i.title|escape}></a>
                            <{else}>
                                <span class="ntb-item-link"><{$i.title|escape}></span>
                            <{/if}>
                            <{if $i.description}><div class="ntb-item-desc"><{$i.description|escape|nl2br}></div><{/if}>
                        </li>
                    <{/foreach}>
                </ul>
                <{elseif $g.style == 'tile'}>
                <div class="ntb-tiles">
                    <{foreach from=$g.items item=i}>
                        <{if $i.is_link}><a class="ntb-tile ntb-item-<{$i.type|escape}> ntb-c-<{$i.color|default:'gray'|escape}>" href="<{$i.href|escape}>"<{if $i.blank}> target="_blank" rel="noopener noreferrer"<{/if}>><{else}><span class="ntb-tile ntb-item-<{$i.type|escape}> ntb-c-<{$i.color|default:'gray'|escape}>"><{/if}>
                            <{if $i.thumb_url}><span class="ntb-thumb"><img src="<{$i.thumb_url|escape}>" alt="" loading="lazy"></span><{else}><span class="ntb-thumb"><{call name=ntbicon kind=$i.file_kind}></span><{/if}>
                            <span class="ntb-tile-title"><{$i.title|escape}></span>
                        <{if $i.is_link}></a><{else}></span><{/if}>
                    <{/foreach}>
                </div>
                <{else}>
                <div class="ntb-grid ntb-grid-<{$g.style|escape}> ntb-cols-<{$t.columns|default:3|escape}>">
                    <{foreach from=$g.items item=i}>
                        <{if $g.style == 'button'}>
                            <{if $i.is_link}><a class="ntb-bt ntb-item-<{$i.type|escape}> ntb-c-<{$i.color|default:'blue'|escape}>" href="<{$i.href|escape}>"<{if $i.blank}> target="_blank" rel="noopener noreferrer"<{/if}>><{$i.title|escape}></a><{else}><span class="ntb-bt ntb-item-<{$i.type|escape}> ntb-c-<{$i.color|default:'blue'|escape}>"><{$i.title|escape}></span><{/if}>
                        <{else}>
                            <div class="ntb-card ntb-card-<{$g.style|escape}> ntb-item-<{$i.type|escape}><{if $i.color}> ntb-c-<{$i.color|escape}><{/if}>">
                                <{if $g.style == 'image_card'}>
                                    <div class="ntb-thumb"><{if $i.thumb_url}><img src="<{$i.thumb_url|escape}>" alt="" loading="lazy"><{else}><{call name=ntbicon kind=$i.file_kind}><{/if}></div>
                                <{/if}>
                                <div class="ntb-card-body">
                                    <div class="ntb-card-title"><{if $i.is_link}><a class="ntb-item-link ntb-card-link" href="<{$i.href|escape}>"<{if $i.blank}> target="_blank" rel="noopener noreferrer"<{/if}>><{$i.title|escape}></a><{else}><span class="ntb-item-link"><{$i.title|escape}></span><{/if}></div>
                                    <{if $i.recommender}><div class="ntb-card-rec"><{$smarty.const._MD_NKFISH_TAB_RECOMMENDER}><{$i.recommender|escape}></div><{/if}>
                                    <{if $i.description}><div class="ntb-item-desc"><{$i.description|escape|nl2br}></div><{/if}>
                                    <{if $i.type == 'file'}><div class="ntb-file-meta"><{$i.orig_name|escape}>（<{$i.size_label|escape}>）</div><{/if}>
                                </div>
                            </div>
                        <{/if}>
                    <{/foreach}>
                </div>
                <{/if}>
                <{/foreach}>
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
        show(name);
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
        <p><input type="password" id="ntb-passcode" name="passcode" class="form-control" autocomplete="current-password" required></p>
        <input type="hidden" name="op" value="zone_pass">
        <input type="hidden" name="zone_id" value="<{$zone.zone_id}>">
        <input type="hidden" name="return_to" value="<{if $standalone|default:0}>page<{else}>zone<{/if}>">
        <{$token_html}>
        <button type="submit" class="ntb-btn ntb-btn-primary"><{$smarty.const._MD_NKFISH_TAB_PASS_SUBMIT}></button>
    </form>
<{/if}>
