<{* 後台專區列表。變數：zones（zone_id, title, has_pass, sort, enabled, hidden, tab_count, item_count）、token_form、action_file。排序與啟用在同一個 POST 表單；刪除表單放在大表單外，按鈕用 form 屬性指向 *}>
<div class="mb-3">
    <a class="ntb-btn ntb-btn-primary" href="<{$action_file}>?op=zone_create"><{$smarty.const._AM_NKFISH_TAB_ZONE_ADD}></a>
</div>
<form action="<{$action_file}>" method="post" id="ntb-bulk-form">
    <input type="hidden" name="op" value="zone_sort">
    <{$token_form}>
    <div class="table-responsive">
    <table class="table table-striped table-bordered align-middle">
        <thead>
            <tr>
                <th><{$smarty.const._AM_NKFISH_TAB_ZONE_TITLE}></th>
                <th><{$smarty.const._AM_NKFISH_TAB_ZONE_HAS_PASS}></th>
                <th><{$smarty.const._AM_NKFISH_TAB_ZONE_SORT}></th>
                <th><{$smarty.const._AM_NKFISH_TAB_ZONE_ENABLED}></th>
                <th><{$smarty.const._AM_NKFISH_TAB_ZONE_HIDDEN}></th>
                <th><{$smarty.const._AM_NKFISH_TAB_ZONE_TAB_COUNT}></th>
                <th><{$smarty.const._AM_NKFISH_TAB_ZONE_ITEM_COUNT}></th>
                <th><{$smarty.const._AM_NKFISH_TAB_OPERATIONS}></th>
            </tr>
        </thead>
        <tbody>
            <{foreach from=$zones item=z}>
                <tr>
                    <td><a href="zone.php?zone_id=<{$z.zone_id}>"><{$z.title|escape}></a><{if $z.hidden|default:0}> <span class="badge bg-secondary"><{$smarty.const._AM_NKFISH_TAB_ZONE_HIDDEN}></span><{/if}></td>
                    <td><{if $z.has_pass}><{$smarty.const._AM_NKFISH_TAB_YES}><{else}><{$smarty.const._AM_NKFISH_TAB_NO}><{/if}></td>
                    <td><input type="number" name="sort[<{$z.zone_id}>]" aria-label="<{$smarty.const._AM_NKFISH_TAB_ARIA_SORT|replace:'%s':$z.title|escape}>" value="<{$z.sort|default:0}>" min="0" max="32767" class="form-control" style="width:6em"></td>
                    <td><input type="checkbox" name="enabled[]" aria-label="<{$smarty.const._AM_NKFISH_TAB_ARIA_ENABLED|replace:'%s':$z.title|escape}>" value="<{$z.zone_id}>"<{if $z.enabled}> checked<{/if}>></td>
                    <td><input type="checkbox" name="hidden[]" aria-label="<{$smarty.const._AM_NKFISH_TAB_ARIA_HIDDEN|replace:'%s':$z.title|escape}>" value="<{$z.zone_id}>"<{if $z.hidden|default:0}> checked<{/if}>></td>
                    <td><{$z.tab_count|default:0}></td>
                    <td><{$z.item_count|default:0}></td>
                    <td>
                        <a class="ntb-btn ntb-btn-secondary" href="zone.php?zone_id=<{$z.zone_id}>"><{$smarty.const._AM_NKFISH_TAB_ZONE_ENTER}></a>
                        <a class="ntb-btn ntb-btn-secondary" href="editor.php?zone_id=<{$z.zone_id}>"><{$smarty.const._AM_NKFISH_TAB_EDITOR_OPEN}></a>
                        <a class="ntb-btn ntb-btn-primary" href="<{$action_file}>?op=zone_edit&amp;zone_id=<{$z.zone_id}>"><{$smarty.const._AM_NKFISH_TAB_EDIT}></a>
                        <button type="submit" form="ntb-del-<{$z.zone_id}>" class="ntb-btn ntb-btn-danger"><{$smarty.const._AM_NKFISH_TAB_DELETE}></button>
                    </td>
                </tr>
            <{foreachelse}>
                <tr><td colspan="8" class="text-center"><{$smarty.const._AM_NKFISH_TAB_ZONE_EMPTY}></td></tr>
            <{/foreach}>
        </tbody>
    </table>
    </div>
    <{if $zones}>
        <div class="mb-3">
            <button type="submit" class="ntb-btn ntb-btn-primary"><{$smarty.const._AM_NKFISH_TAB_BULK_SAVE_BTN}></button>
        </div>
    <{/if}>
</form>
<{foreach from=$zones item=z}>
    <form action="<{$action_file}>" method="post" id="ntb-del-<{$z.zone_id}>" class="d-none" onsubmit="return confirm('<{$smarty.const._AM_NKFISH_TAB_ZONE_DELETE_CONFIRM|escape:'javascript'}>');">
        <input type="hidden" name="op" value="zone_destroy">
        <input type="hidden" name="zone_id" value="<{$z.zone_id}>">
        <{$token_form}>
    </form>
<{/foreach}>
