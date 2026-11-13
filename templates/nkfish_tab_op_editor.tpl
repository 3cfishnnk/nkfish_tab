<{* 後台視覺編排頁。變數：no_zones（1 = 沒有任何專區）、overview_url、zone（zone_id, title, has_pass）、zones（zone_id, title, enabled）、tabs（tab_id, title, enabled, has_pass）、current_tab（沒有頁籤時為空）、preview_html（目前頁籤預覽，已含 ntb-tabs ntbe-preview 外框）、front_url、workspace_url、ajax_url、upload_limit（位元組）、editor_token。
   所有背景請求由 js/editor.js 送到 ajax.php；沒有 JS 時只能看（切換專區按鈕、頁籤連結仍可用） *}>
<{if $no_zones}>
    <div class="alert alert-info" id="ntbe-no-zones"><a href="<{$overview_url}>"><{$smarty.const._AM_NKFISH_TAB_EDITOR_NO_ZONES}></a></div>
<{else}>
<div class="ntbe" id="ntbe-root" data-token="<{$editor_token|escape}>" data-upload-limit="<{$upload_limit|escape}>" data-ajax="<{$ajax_url|escape}>" data-zone-id="<{$zone.zone_id}>" data-tab-id="<{if $current_tab}><{$current_tab.tab_id}><{else}>0<{/if}>" data-editor-url="editor.php" data-msg-busy="<{$smarty.const._AM_NKFISH_TAB_EDITOR_BUSY|escape}>" data-msg-conn-fail="<{$smarty.const._AM_NKFISH_TAB_EDITOR_CONN_FAIL|escape}>" data-msg-refresh="<{$smarty.const._AM_NKFISH_TAB_EDITOR_REFRESH|escape}>" data-msg-tab-added="<{$smarty.const._AM_NKFISH_TAB_EDITOR_TAB_ADDED|escape}>" data-msg-error="<{$smarty.const._AM_NKFISH_TAB_EDITOR_ERR_GENERIC|escape}>" data-msg-close="<{$smarty.const._AM_NKFISH_TAB_EDITOR_CLOSE|escape}>" data-msg-ok="<{$smarty.const._AM_NKFISH_TAB_EDITOR_OK|escape}>" data-msg-cancel="<{$smarty.const._AM_NKFISH_TAB_EDITOR_CANCEL|escape}>" data-msg-delete-title="<{$smarty.const._AM_NKFISH_TAB_EDITOR_DELETE_TITLE|escape}>" data-msg-delete-body="<{$smarty.const._AM_NKFISH_TAB_EDITOR_DELETE_BODY|escape}>" data-msg-delete-ok="<{$smarty.const._AM_NKFISH_TAB_EDITOR_DELETE_OK|escape}>" data-msg-deleted="<{$smarty.const._AM_NKFISH_TAB_EDITOR_DELETED|escape}>" data-msg-order-saved="<{$smarty.const._AM_NKFISH_TAB_EDITOR_ORDER_SAVED|escape}>" data-msg-drag-handle="<{$smarty.const._AM_NKFISH_TAB_EDITOR_DRAG_HANDLE|escape}>">
    <div class="ntbe-topbar d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <form action="editor.php" method="get" id="ntbe-zone-form" class="d-flex align-items-center gap-2 mb-0">
            <label class="mb-0" for="ntbe-zone-select"><{$smarty.const._AM_NKFISH_TAB_EDITOR_ZONE}></label>
            <select name="zone_id" id="ntbe-zone-select" class="form-select" style="width:auto">
                <{foreach from=$zones item=z}>
                    <option value="<{$z.zone_id}>"<{if $z.zone_id == $zone.zone_id}> selected<{/if}>><{$z.title|escape}><{if !$z.enabled}><{$smarty.const._AM_NKFISH_TAB_WS_DISABLED_MARK}><{/if}></option>
                <{/foreach}>
            </select>
            <button type="submit" class="ntb-btn ntb-btn-secondary" id="ntbe-zone-go"><{$smarty.const._AM_NKFISH_TAB_WS_SWITCH_BTN}></button>
        </form>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <a class="ntb-btn ntb-btn-secondary" id="ntbe-front-link" href="<{$front_url|escape}>" target="_blank" rel="noopener"><{$smarty.const._AM_NKFISH_TAB_EDITOR_VIEW_FRONT}></a>
            <a class="ntb-btn ntb-btn-secondary" id="ntbe-classic-link" href="<{$workspace_url|escape}>"><{$smarty.const._AM_NKFISH_TAB_EDITOR_CLASSIC}></a>
        </div>
    </div>

    <div class="ntbe-layout">
        <nav class="ntbe-side" id="ntbe-side" aria-label="<{$smarty.const._AM_NKFISH_TAB_EDITOR_TABS|escape}>">
            <h4 class="ntbe-side-h"><{$smarty.const._AM_NKFISH_TAB_EDITOR_TABS}></h4>
            <ul class="ntbe-tablist" id="ntbe-tablist">
                <{foreach from=$tabs item=t}>
                    <li class="ntbe-tab<{if $current_tab && $t.tab_id == $current_tab.tab_id}> is-current<{/if}><{if !$t.enabled}> ntbe-off<{/if}>" data-tab-id="<{$t.tab_id}>">
                        <a class="ntbe-tab-link" href="editor.php?zone_id=<{$zone.zone_id}>&amp;tab_id=<{$t.tab_id}>"<{if $current_tab && $t.tab_id == $current_tab.tab_id}> aria-current="true"<{/if}>><span class="ntbe-tab-title"><{$t.title|escape}></span><{if $t.has_pass}> <span class="ntb-lock" title="<{$smarty.const._AM_NKFISH_TAB_ZONE_HAS_PASS|escape}>"><span aria-hidden="true">&#128274;</span></span><{/if}><{if !$t.enabled}> <span class="ntbe-off-label">(<{$smarty.const._AM_NKFISH_TAB_EDITOR_DISABLED}>)</span><{/if}></a>
                        <a class="ntbe-tab-gear" href="tab.php?op=tab_edit&amp;tab_id=<{$t.tab_id}>" title="<{$smarty.const._AM_NKFISH_TAB_EDITOR_TAB_SETTINGS|escape}>" aria-label="<{$smarty.const._AM_NKFISH_TAB_EDITOR_TAB_SETTINGS|escape}>"><i class="fa fa-cog" aria-hidden="true"></i></a>
                    </li>
                <{/foreach}>
            </ul>
            <form id="ntbe-quick-form" class="ntbe-quick" action="editor.php" method="post" onsubmit="return false;">
                <label class="form-label" for="ntbe-quick-title"><{$smarty.const._AM_NKFISH_TAB_EDITOR_QUICK_LABEL}></label>
                <div class="input-group">
                    <input type="text" class="form-control" id="ntbe-quick-title" name="title" maxlength="100" autocomplete="off" placeholder="<{$smarty.const._AM_NKFISH_TAB_EDITOR_QUICK_PLACEHOLDER|escape}>">
                    <button type="submit" class="ntb-btn ntb-btn-primary" id="ntbe-quick-btn"><{$smarty.const._AM_NKFISH_TAB_EDITOR_QUICK_BTN}></button>
                </div>
            </form>
            <template id="ntbe-tab-template">
                <li class="ntbe-tab" data-tab-id="">
                    <a class="ntbe-tab-link" href=""><span class="ntbe-tab-title"></span></a>
                    <a class="ntbe-tab-gear" href="" data-href-base="tab.php?op=tab_edit&amp;tab_id=" title="<{$smarty.const._AM_NKFISH_TAB_EDITOR_TAB_SETTINGS|escape}>" aria-label="<{$smarty.const._AM_NKFISH_TAB_EDITOR_TAB_SETTINGS|escape}>"><i class="fa fa-cog" aria-hidden="true"></i></a>
                </li>
            </template>
        </nav>

        <main class="ntbe-main" id="ntbe-main">
            <div id="ntbe-preview-area" class="ntbe-preview-area"><{if $current_tab}><{$preview_html}><{else}><div class="ntbe-empty" id="ntbe-empty"><p class="ntbe-empty-title"><{$smarty.const._AM_NKFISH_TAB_EDITOR_EMPTY}></p><p class="ntbe-empty-hint"><{$smarty.const._AM_NKFISH_TAB_EDITOR_EMPTY_HINT}></p></div><{/if}></div>
        </main>

        <aside class="ntbe-panel" id="ntbe-panel" hidden aria-label="<{$smarty.const._AM_NKFISH_TAB_EDITOR_PANEL|escape}>"></aside>
    </div>

    <div class="ntbe-notices" id="ntbe-notices" aria-label="<{$smarty.const._AM_NKFISH_TAB_EDITOR_NOTICES|escape}>"></div>
</div>
<{/if}>
