<{* 後台專區工作台。變數：zone（zone_id, title, has_pass, enabled, standalone, page_url）、zones（全部專區：zone_id, title, enabled）、tabs（tab_id, title, sort, enabled, has_pass, item_count）、current_tab（沒有頁籤時為空）、items（item_id, type, title, url, orig_name, file_size_text, sort, enabled, new_window）、token_form、overview_url。
   所有寫入都 POST 到 tab.php／item.php；刪除表單放在最後，按鈕用 form 屬性指向，避免巢狀 form *}>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb mb-0 ntb-ws-crumb">
            <li class="breadcrumb-item"><a href="<{$overview_url}>"><{$smarty.const._AM_NKFISH_TAB_WS_OVERVIEW}></a></li>
            <li class="breadcrumb-item active" aria-current="page"><{$zone.title|escape}><{if $zone.has_pass}> <span class="ntb-lock" title="<{$smarty.const._AM_NKFISH_TAB_ZONE_HAS_PASS|escape}>"><span aria-hidden="true">&#128274;</span></span><{/if}></li>
        </ol>
    </nav>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <form action="zone.php" method="get" id="ntb-zone-switch" class="d-flex align-items-center gap-2 mb-0">
            <label class="mb-0" for="ntb-zone-select"><{$smarty.const._AM_NKFISH_TAB_WS_SWITCH_ZONE}></label>
            <select name="zone_id" id="ntb-zone-select" class="form-select" style="width:auto">
                <{foreach from=$zones item=z}>
                    <option value="<{$z.zone_id}>"<{if $z.zone_id == $zone.zone_id}> selected<{/if}>><{$z.title|escape}><{if !$z.enabled}><{$smarty.const._AM_NKFISH_TAB_WS_DISABLED_MARK}><{/if}></option>
                <{/foreach}>
            </select>
            <button type="submit" class="ntb-btn ntb-btn-secondary" id="ntb-zone-switch-btn"><{$smarty.const._AM_NKFISH_TAB_WS_SWITCH_BTN}></button>
        </form>
        <a class="ntb-btn ntb-btn-primary" id="ntb-ws-editor-link" href="editor.php?zone_id=<{$zone.zone_id}><{if $current_tab}>&amp;tab_id=<{$current_tab.tab_id}><{/if}>"><{$smarty.const._AM_NKFISH_TAB_EDITOR_OPEN}></a>
        <a class="ntb-btn ntb-btn-primary" href="main.php?op=zone_edit&amp;zone_id=<{$zone.zone_id}>"><{$smarty.const._AM_NKFISH_TAB_WS_ZONE_SETTINGS}></a>
    </div>
</div>

<div class="mb-3" id="ntb-ws-pageurl">
    <label class="form-label" for="ntb-ws-pageurl-input"><{$smarty.const._AM_NKFISH_TAB_WS_PAGE_URL}></label>
    <input type="text" class="form-control" id="ntb-ws-pageurl-input" readonly value="<{$zone.page_url|escape}>" onfocus="this.select()" aria-describedby="ntb-ws-pageurl-help">
    <div class="form-text" id="ntb-ws-pageurl-help"><{$smarty.const._AM_NKFISH_TAB_WS_PAGE_URL_HELP}></div>
</div>

<div class="row">
    <div class="col-md-4 col-lg-3 mb-3" id="ntb-ws-side">
        <h4 class="mb-2"><{$smarty.const._AM_NKFISH_TAB_WS_TABS}></h4>
        <div class="list-group mb-3" id="ntb-ws-tablist">
            <{foreach from=$tabs item=t}>
                <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center ntb-ws-tab<{if $current_tab && $t.tab_id == $current_tab.tab_id}> active ntb-ws-tab-current<{/if}>" href="zone.php?zone_id=<{$zone.zone_id}>&amp;tab_id=<{$t.tab_id}>"<{if $current_tab && $t.tab_id == $current_tab.tab_id}> aria-current="true"<{/if}>>
                    <span class="ntb-ws-tab-title"><{if !$t.enabled}><span class="ntb-ws-off">(<{$smarty.const._AM_NKFISH_TAB_WS_DISABLED}>)</span> <{/if}><{$t.title|escape}><{if $t.has_pass}> <span class="ntb-lock" title="<{$smarty.const._AM_NKFISH_TAB_ZONE_HAS_PASS|escape}>"><span aria-hidden="true">&#128274;</span></span><{/if}></span>
                    <span class="badge bg-secondary rounded-pill ntb-ws-count"><{$t.item_count|default:0}></span>
                </a>
            <{foreachelse}>
                <div class="list-group-item text-muted ntb-ws-notabs-side"><{$smarty.const._AM_NKFISH_TAB_TAB_EMPTY}></div>
            <{/foreach}>
        </div>

        <form action="tab.php" method="post" id="ntb-quick-tab" class="mb-3">
            <input type="hidden" name="op" value="tab_quick_store">
            <input type="hidden" name="zone_id" value="<{$zone.zone_id}>">
            <input type="hidden" name="current_tab_id" value="<{if $current_tab}><{$current_tab.tab_id}><{else}>0<{/if}>">
            <{$token_form}>
            <label class="form-label" for="ntb-quick-title"><{$smarty.const._AM_NKFISH_TAB_WS_QUICK_ADD}></label>
            <div class="input-group">
                <input type="text" class="form-control" id="ntb-quick-title" name="title" maxlength="100" required placeholder="<{$smarty.const._AM_NKFISH_TAB_TAB_TITLE|escape}>">
                <button type="submit" class="ntb-btn ntb-btn-primary"><{$smarty.const._AM_NKFISH_TAB_WS_QUICK_BTN}></button>
            </div>
        </form>

        <{if $tabs}>
            <details id="ntb-tabsort-box">
                <summary class="mb-2"><{$smarty.const._AM_NKFISH_TAB_WS_TABSORT}></summary>
                <form action="tab.php" method="post" id="ntb-tabsort-form">
                    <input type="hidden" name="op" value="tab_sort">
                    <input type="hidden" name="zone_id" value="<{$zone.zone_id}>">
                    <input type="hidden" name="tab_id" value="<{if $current_tab}><{$current_tab.tab_id}><{else}>0<{/if}>">
                    <{$token_form}>
                    <div class="table-responsive"><table class="table table-sm table-bordered align-middle">
                        <thead>
                            <tr>
                                <th><{$smarty.const._AM_NKFISH_TAB_ZONE_SORT}></th>
                                <th><{$smarty.const._AM_NKFISH_TAB_ZONE_ENABLED}></th>
                                <th><{$smarty.const._AM_NKFISH_TAB_TAB_TITLE}></th>
                                <th><{$smarty.const._AM_NKFISH_TAB_OPERATIONS}></th>
                            </tr>
                        </thead>
                        <tbody>
                            <{foreach from=$tabs item=t}>
                                <tr>
                                    <td><input type="number" name="sort[<{$t.tab_id}>]" aria-label="<{$smarty.const._AM_NKFISH_TAB_ARIA_SORT|replace:'%s':$t.title|escape}>" value="<{$t.sort|default:0}>" min="0" max="32767" class="form-control" style="width:5.5em"></td>
                                    <td><input type="checkbox" name="enabled[]" aria-label="<{$smarty.const._AM_NKFISH_TAB_ARIA_ENABLED|replace:'%s':$t.title|escape}>" value="<{$t.tab_id}>"<{if $t.enabled}> checked<{/if}>></td>
                                    <td><{$t.title|escape}></td>
                                    <td>
                                        <a class="ntb-btn ntb-btn-primary" href="tab.php?op=tab_edit&amp;tab_id=<{$t.tab_id}>"><{$smarty.const._AM_NKFISH_TAB_WS_SETTINGS}></a>
                                        <button type="submit" form="ntb-tdel-<{$t.tab_id}>" class="ntb-btn ntb-btn-danger"><{$smarty.const._AM_NKFISH_TAB_DELETE}></button>
                                    </td>
                                </tr>
                            <{/foreach}>
                        </tbody>
                    </table></div>
                    <button type="submit" class="ntb-btn ntb-btn-primary"><{$smarty.const._AM_NKFISH_TAB_BULK_SAVE_BTN}></button>
                </form>
            </details>
        <{/if}>
    </div>

    <div class="col-md-8 col-lg-9" id="ntb-ws-main">
        <{if $current_tab}>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h4 class="mb-0 ntb-ws-tab-h"><{$current_tab.title|escape}><{if $current_tab.has_pass}> <span class="ntb-lock" title="<{$smarty.const._AM_NKFISH_TAB_ZONE_HAS_PASS|escape}>"><span aria-hidden="true">&#128274;</span></span><{/if}><{if !$current_tab.enabled}> <span class="ntb-ws-off">(<{$smarty.const._AM_NKFISH_TAB_WS_DISABLED}>)</span><{/if}></h4>
                <a class="ntb-btn ntb-btn-secondary" id="ntb-tab-settings" href="tab.php?op=tab_edit&amp;tab_id=<{$current_tab.tab_id}>"><{$smarty.const._AM_NKFISH_TAB_WS_TAB_SETTINGS}></a>
            </div>
            <div class="mb-3">
                <a class="ntb-btn ntb-btn-primary" id="ntb-add-link" href="item.php?op=item_create&amp;tab_id=<{$current_tab.tab_id}>&amp;type=link"><{$smarty.const._AM_NKFISH_TAB_WS_ADD_LINK}></a>
                <a class="ntb-btn ntb-btn-primary" id="ntb-add-file" href="item.php?op=item_create&amp;tab_id=<{$current_tab.tab_id}>&amp;type=file"><{$smarty.const._AM_NKFISH_TAB_WS_ADD_FILE}></a>
            </div>
            <form action="item.php" method="post" id="ntb-bulk-form">
                <input type="hidden" name="op" value="item_sort">
                <input type="hidden" name="tab_id" value="<{$current_tab.tab_id}>">
                <{$token_form}>
                <div class="table-responsive"><table class="table table-striped table-bordered align-middle">
                    <thead>
                        <tr>
                            <th><{$smarty.const._AM_NKFISH_TAB_ZONE_SORT}></th>
                            <th><{$smarty.const._AM_NKFISH_TAB_ZONE_ENABLED}></th>
                            <th><{$smarty.const._AM_NKFISH_TAB_ITEM_TYPE}></th>
                            <th><{$smarty.const._AM_NKFISH_TAB_ITEM_TITLE}></th>
                            <th><{$smarty.const._AM_NKFISH_TAB_ITEM_TARGET}></th>
                            <th><{$smarty.const._AM_NKFISH_TAB_OPERATIONS}></th>
                        </tr>
                    </thead>
                    <tbody>
                        <{foreach from=$items item=i}>
                            <tr>
                                <td><input type="number" name="sort[<{$i.item_id}>]" aria-label="<{$smarty.const._AM_NKFISH_TAB_ARIA_SORT|replace:'%s':$i.title|escape}>" value="<{$i.sort|default:0}>" min="0" max="32767" class="form-control" style="width:6em"></td>
                                <td><input type="checkbox" name="enabled[]" aria-label="<{$smarty.const._AM_NKFISH_TAB_ARIA_ENABLED|replace:'%s':$i.title|escape}>" value="<{$i.item_id}>"<{if $i.enabled}> checked<{/if}>></td>
                                <td><{if $i.type == 'file'}><{$smarty.const._AM_NKFISH_TAB_ITEM_TYPE_FILE}><{else}><{$smarty.const._AM_NKFISH_TAB_ITEM_TYPE_LINK}><{/if}></td>
                                <td class="ntb-ws-item-title"><{$i.title|escape}><{if $i.thumb_wait|default:0 > 0}> <span class="ntb-ws-thumb-wait badge bg-info text-dark"><{$smarty.const._AM_NKFISH_TAB_THUMB_WAITING}></span><{/if}></td>
                                <td>
                                    <{if $i.type == 'file'}>
                                        <{$i.orig_name|escape}><{if $i.file_size_text}>（<{$i.file_size_text|escape}>）<{/if}>
                                    <{else}>
                                        <{$i.url|escape}>
                                    <{/if}>
                                </td>
                                <td>
                                    <a class="ntb-btn ntb-btn-primary" href="item.php?op=item_edit&amp;item_id=<{$i.item_id}>"><{$smarty.const._AM_NKFISH_TAB_EDIT}></a>
                                    <button type="submit" form="ntb-idel-<{$i.item_id}>" class="ntb-btn ntb-btn-danger"><{$smarty.const._AM_NKFISH_TAB_DELETE}></button>
                                </td>
                            </tr>
                        <{foreachelse}>
                            <tr><td colspan="6" class="text-center"><{$smarty.const._AM_NKFISH_TAB_ITEM_EMPTY}></td></tr>
                        <{/foreach}>
                    </tbody>
                </table></div>
                <{if $items}>
                    <div class="mb-3">
                        <button type="submit" class="ntb-btn ntb-btn-primary"><{$smarty.const._AM_NKFISH_TAB_BULK_SAVE_BTN}></button>
                    </div>
                <{/if}>
            </form>
        <{else}>
            <div class="alert alert-info" id="ntb-ws-notabs"><{$smarty.const._AM_NKFISH_TAB_WS_NO_TABS}></div>
        <{/if}>
    </div>
</div>

<{foreach from=$tabs item=t}>
    <form action="tab.php" method="post" id="ntb-tdel-<{$t.tab_id}>" class="d-none" onsubmit="return confirm('<{$smarty.const._AM_NKFISH_TAB_TAB_DELETE_CONFIRM|escape:'javascript'}>');">
        <input type="hidden" name="op" value="tab_destroy">
        <input type="hidden" name="tab_id" value="<{$t.tab_id}>">
        <{$token_form}>
    </form>
<{/foreach}>
<{foreach from=$items item=i}>
    <form action="item.php" method="post" id="ntb-idel-<{$i.item_id}>" class="d-none" onsubmit="return confirm('<{$smarty.const._AM_NKFISH_TAB_ITEM_DELETE_CONFIRM|escape:'javascript'}>');">
        <input type="hidden" name="op" value="item_destroy">
        <input type="hidden" name="item_id" value="<{$i.item_id}>">
        <{$token_form}>
    </form>
<{/foreach}>
<{literal}>
<script>
    (function () {
        // 有 JS 時選了專區就自動切換；沒有 JS 時按「切換」按鈕
        var sel = document.getElementById('ntb-zone-select');
        var form = document.getElementById('ntb-zone-switch');
        if (!sel || !form) { return; }
        sel.addEventListener('change', function () { form.submit(); });
    })();
</script>
<{/literal}>
