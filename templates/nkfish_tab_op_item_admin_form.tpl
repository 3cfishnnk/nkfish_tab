<{* 後台項目表單。變數：zone、tab、back_url、overview_url、item（type, title, description, url, sort, enabled, new_window, orig_name, file_size_text）、item_id、errors、next_op、upload_limit_text、allowed_ext、token_form、action_file *}>
<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb mb-0 ntb-ws-crumb">
        <li class="breadcrumb-item"><a href="<{$overview_url}>"><{$smarty.const._AM_NKFISH_TAB_WS_OVERVIEW}></a></li>
        <li class="breadcrumb-item"><a href="<{$back_url|escape}>"><{$zone.title|escape}> / <{$tab.title|escape}></a></li>
        <li class="breadcrumb-item active" aria-current="page"><{if $item_id > 0}><{$smarty.const._AM_NKFISH_TAB_EDIT}><{else}><{$smarty.const._AM_NKFISH_TAB_ITEM_ADD}><{/if}></li>
    </ol>
</nav>
<{if $errors}>
    <div class="alert alert-danger">
        <ul class="mb-0">
            <{foreach from=$errors item=e}><li><{$e|escape}></li><{/foreach}>
        </ul>
    </div>
<{/if}>
<form action="<{$action_file}>?tab_id=<{$tab.tab_id|intval}><{if $item_id > 0}>&item_id=<{$item_id|intval}><{/if}>" method="post" enctype="multipart/form-data" id="itemForm">
    <div class="mb-3">
        <label class="form-label" for="item_type"><{$smarty.const._AM_NKFISH_TAB_ITEM_TYPE}></label>
        <select class="form-select form-control" id="item_type" name="type">
            <option value="link"<{if $item.type != 'file'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_ITEM_TYPE_LINK}></option>
            <option value="file"<{if $item.type == 'file'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_ITEM_TYPE_FILE}></option>
        </select>
    </div>
    <div class="mb-3">
        <label class="form-label" for="item_title"><{$smarty.const._AM_NKFISH_TAB_ITEM_TITLE}></label>
        <input type="text" class="form-control" id="item_title" name="title" maxlength="200" required value="<{$item.title|escape}>">
    </div>
    <div class="mb-3">
        <label class="form-label" for="item_description"><{$smarty.const._AM_NKFISH_TAB_ITEM_DESCRIPTION}></label>
        <textarea class="form-control" id="item_description" name="description" rows="3"><{$item.description|escape}></textarea>
    </div>
    <div class="mb-3" id="itemUrlRow">
        <label class="form-label" for="item_url"><{$smarty.const._AM_NKFISH_TAB_ITEM_URL}></label>
        <input type="text" class="form-control" id="item_url" name="url" maxlength="1000" placeholder="https://" value="<{$item.url|escape}>">
        <div class="form-text"><{$smarty.const._AM_NKFISH_TAB_ITEM_URL_HELP}></div>
    </div>
    <div class="mb-3" id="itemFileRow">
        <label class="form-label" for="item_file"><{$smarty.const._AM_NKFISH_TAB_ITEM_FILE}></label>
        <{if $item_id > 0 && $item.orig_name}>
            <div class="mb-1"><{$smarty.const._AM_NKFISH_TAB_ITEM_CURRENT_FILE}><{$item.orig_name|escape}><{if $item.file_size_text}>（<{$item.file_size_text|escape}>）<{/if}></div>
        <{/if}>
        <input type="file" class="form-control" id="item_file" name="file">
        <div class="form-text">
            <{if $item_id > 0}><{$smarty.const._AM_NKFISH_TAB_ITEM_FILE_KEEP}><{/if}>
            <{if $upload_limit_text}><{$smarty.const._AM_NKFISH_TAB_ITEM_FILE_LIMIT}><{$upload_limit_text|escape}>。<{/if}>
            <{$smarty.const._AM_NKFISH_TAB_ITEM_FILE_EXT}><{$allowed_ext|escape}>
        </div>
    </div>
    <div class="mb-3">
        <label class="form-label" for="item_sort"><{$smarty.const._AM_NKFISH_TAB_ZONE_SORT}></label>
        <input type="number" class="form-control" id="item_sort" name="sort" min="0" max="32767" value="<{$item.sort|intval}>">
    </div>
    <div class="mb-3 form-check">
        <input type="checkbox" class="form-check-input" id="item_enabled" name="enabled" value="1"<{if $item.enabled}> checked<{/if}>>
        <label class="form-check-label" for="item_enabled"><{$smarty.const._AM_NKFISH_TAB_ZONE_ENABLED}></label>
    </div>
    <div class="mb-3 form-check">
        <input type="checkbox" class="form-check-input" id="item_new_window" name="new_window" value="1"<{if $item.new_window}> checked<{/if}>>
        <label class="form-check-label" for="item_new_window"><{$smarty.const._AM_NKFISH_TAB_ITEM_NEW_WINDOW}></label>
    </div>
    <div class="mb-3">
        <input type="hidden" name="op" value="<{$next_op}>">
        <input type="hidden" name="tab_id" value="<{$tab.tab_id|intval}>">
        <input type="hidden" name="item_id" value="<{$item_id|intval}>">
        <{$token_form}>
        <button type="submit" class="ntb-btn ntb-btn-primary"><{$smarty.const._AM_NKFISH_TAB_SAVE}></button>
        <a class="ntb-btn ntb-btn-secondary" href="<{$back_url|escape}>"><{$smarty.const._AM_NKFISH_TAB_CANCEL}></a>
    </div>
</form>
<{literal}>
<script>
    (function () {
        // 依類型切換顯示網址欄或上傳欄；沒有 JS 時兩欄都顯示
        var sel = document.getElementById('item_type');
        var urlRow = document.getElementById('itemUrlRow');
        var fileRow = document.getElementById('itemFileRow');
        if (!sel || !urlRow || !fileRow) { return; }
        function sync() {
            var isFile = sel.value === 'file';
            urlRow.style.display = isFile ? 'none' : '';
            fileRow.style.display = isFile ? '' : 'none';
        }
        sel.addEventListener('change', sync);
        sync();
    })();
</script>
<{/literal}>
