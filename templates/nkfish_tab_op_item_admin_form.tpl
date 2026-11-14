<{* 後台項目表單。變數：zone、tab、back_url、overview_url、item（type, title, description, url, sort, enabled, new_window, orig_name, file_size_text, display_style, color, recommender, thumb_name, thumb_source）、item_id、errors、next_op、upload_limit_text、allowed_ext、token_form、action_file *}>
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
<form action="<{$action_file}>?tab_id=<{$tab.tab_id}><{if $item_id > 0}>&item_id=<{$item_id|default:0}><{/if}>" method="post" enctype="multipart/form-data" id="itemForm">
    <div class="mb-3">
        <label class="form-label" for="item_type"><{$smarty.const._AM_NKFISH_TAB_ITEM_TYPE}></label>
        <select class="form-select" id="item_type" name="type">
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
        <label class="form-label" for="item_style"><{$smarty.const._AM_NKFISH_TAB_ITEM_STYLE}></label>
        <select class="form-select" id="item_style" name="display_style">
            <option value="text"<{if $item.display_style == '' || $item.display_style == 'text'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_ITEM_STYLE_TEXT}></option>
            <option value="button"<{if $item.display_style == 'button'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_ITEM_STYLE_BUTTON}></option>
            <option value="card"<{if $item.display_style == 'card'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_ITEM_STYLE_CARD}></option>
            <option value="image_card"<{if $item.display_style == 'image_card'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_ITEM_STYLE_IMAGE_CARD}></option>
            <option value="tile"<{if $item.display_style == 'tile'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_ITEM_STYLE_TILE}></option>
        </select>
    </div>
    <div class="mb-3">
        <label class="form-label" for="item_color"><{$smarty.const._AM_NKFISH_TAB_ITEM_COLOR}></label>
        <div class="d-flex align-items-center gap-2">
            <select class="form-select w-auto" id="item_color" name="color" aria-describedby="item_color_help">
                <option value=""<{if $item.color == ''}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_ITEM_COLOR_DEFAULT}></option>
                <option value="blue"<{if $item.color == 'blue'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_COLOR_BLUE}></option>
                <option value="purple"<{if $item.color == 'purple'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_COLOR_PURPLE}></option>
                <option value="pink"<{if $item.color == 'pink'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_COLOR_PINK}></option>
                <option value="red"<{if $item.color == 'red'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_COLOR_RED}></option>
                <option value="orange"<{if $item.color == 'orange'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_COLOR_ORANGE}></option>
                <option value="green"<{if $item.color == 'green'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_COLOR_GREEN}></option>
                <option value="teal"<{if $item.color == 'teal'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_COLOR_TEAL}></option>
                <option value="gray"<{if $item.color == 'gray'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_COLOR_GRAY}></option>
            </select>
            <span id="item_color_swatch" class="ntb-swatch<{if $item.color}> ntb-c-<{$item.color|escape}><{/if}>" aria-hidden="true"></span>
        </div>
        <div class="form-text" id="item_color_help"><{$smarty.const._AM_NKFISH_TAB_ITEM_COLOR_HELP}></div>
    </div>
    <div class="mb-3">
        <label class="form-label" for="item_recommender"><{$smarty.const._AM_NKFISH_TAB_ITEM_RECOMMENDER}></label>
        <input type="text" class="form-control" id="item_recommender" name="recommender" maxlength="50" aria-describedby="item_recommender_help" value="<{$item.recommender|escape}>">
        <div class="form-text" id="item_recommender_help"><{$smarty.const._AM_NKFISH_TAB_ITEM_RECOMMENDER_HELP}></div>
    </div>
    <fieldset class="mb-3" id="itemThumbRow">
        <legend class="form-label fs-6"><{$smarty.const._AM_NKFISH_TAB_ITEM_THUMB}></legend>
        <{if $item_id > 0 && $item.thumb_name}>
            <div class="mb-2">
                <img class="ntb-thumb-preview" src="../thumb.php?item_id=<{$item_id|default:0}>" alt="目前縮圖">
                <div class="form-text"><{$smarty.const._AM_NKFISH_TAB_ITEM_THUMB_CURRENT}>：<{if $item.thumb_source == 'manual'}><{$smarty.const._AM_NKFISH_TAB_ITEM_THUMB_MANUAL}><{else}><{$smarty.const._AM_NKFISH_TAB_ITEM_THUMB_AUTO}><{/if}></div>
            </div>
        <{else}>
            <div class="form-text mb-2"><{$smarty.const._AM_NKFISH_TAB_ITEM_THUMB_NONE}></div>
        <{/if}>
        <{if $item_id > 0 && $item.thumb_wait|default:0 > 0}>
            <div class="form-text mb-2 ntb-thumb-wait" id="item_thumb_wait"><{$smarty.const._AM_NKFISH_TAB_THUMB_WAITING}></div>
        <{/if}>
        <div class="mb-2">
            <label class="form-label" for="item_thumb"><{$smarty.const._AM_NKFISH_TAB_ITEM_THUMB_UPLOAD}></label>
            <input type="file" class="form-control" id="item_thumb" name="thumb_file" accept="image/jpeg,image/png,image/gif,image/webp" aria-describedby="item_thumb_help">
            <div class="form-text" id="item_thumb_help"><{$smarty.const._AM_NKFISH_TAB_ITEM_THUMB_UPLOAD_HELP}></div>
        </div>
        <{if $item_id > 0 && $item.thumb_name}>
            <div class="form-check mb-2">
                <input type="checkbox" class="form-check-input" id="item_thumb_remove" name="thumb_remove" value="1">
                <label class="form-check-label" for="item_thumb_remove"><{$smarty.const._AM_NKFISH_TAB_ITEM_THUMB_REMOVE}></label>
            </div>
        <{/if}>
        <div class="form-check" id="itemRecaptureRow">
            <input type="checkbox" class="form-check-input" id="item_thumb_recapture" name="thumb_recapture" value="1" aria-describedby="item_recapture_help">
            <label class="form-check-label" for="item_thumb_recapture"><{$smarty.const._AM_NKFISH_TAB_ITEM_THUMB_RECAPTURE}></label>
            <div class="form-text" id="item_recapture_help"><{$smarty.const._AM_NKFISH_TAB_ITEM_THUMB_RECAPTURE_HELP}></div>
        </div>
    </fieldset>
    <div class="mb-3">
        <label class="form-label" for="item_sort"><{$smarty.const._AM_NKFISH_TAB_ZONE_SORT}></label>
        <input type="number" class="form-control" id="item_sort" name="sort" min="0" max="32767" value="<{$item.sort|default:0}>">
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
        <input type="hidden" name="tab_id" value="<{$tab.tab_id}>">
        <input type="hidden" name="item_id" value="<{$item_id|default:0}>">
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
        var recapRow = document.getElementById('itemRecaptureRow');
        var colorSel = document.getElementById('item_color');
        var swatch = document.getElementById('item_color_swatch');
        if (colorSel && swatch) {
            colorSel.addEventListener('change', function () {
                swatch.className = 'ntb-swatch' + (colorSel.value ? ' ntb-c-' + colorSel.value : '');
            });
        }
        if (!sel || !urlRow || !fileRow) { return; }
        function sync() {
            var isFile = sel.value === 'file';
            urlRow.style.display = isFile ? 'none' : '';
            fileRow.style.display = isFile ? '' : 'none';
            if (recapRow) { recapRow.style.display = isFile ? 'none' : ''; }
        }
        sel.addEventListener('change', sync);
        sync();
    })();
</script>
<{/literal}>
