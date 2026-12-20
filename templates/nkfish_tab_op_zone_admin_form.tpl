<{* 後台專區表單。變數：zone（title, description, sort, enabled, hidden, standalone, tab_style, tab_color；不含密碼）、zone_id、has_pass、errors、next_op、token_form、action_file *}>
<{if $errors}>
    <div class="alert alert-danger">
        <ul class="mb-0">
            <{foreach from=$errors item=e}><li><{$e|escape}></li><{/foreach}>
        </ul>
    </div>
<{/if}>
<form action="<{$action_file}>" method="post" id="zoneForm">
    <div class="mb-3">
        <label class="form-label" for="zone_title"><{$smarty.const._AM_NKFISH_TAB_ZONE_TITLE}></label>
        <input type="text" class="form-control" id="zone_title" name="title" maxlength="100" required value="<{$zone.title|escape}>">
    </div>
    <div class="mb-3">
        <label class="form-label" for="zone_description"><{$smarty.const._AM_NKFISH_TAB_ZONE_DESCRIPTION}></label>
        <textarea class="form-control" id="zone_description" name="description" rows="4"><{$zone.description|escape}></textarea>
    </div>
    <div class="mb-3">
        <label class="form-label" for="zone_sort"><{$smarty.const._AM_NKFISH_TAB_ZONE_SORT}></label>
        <input type="number" class="form-control" id="zone_sort" name="sort" min="0" max="32767" value="<{$zone.sort|default:0}>">
    </div>
    <div class="mb-3 form-check">
        <input type="checkbox" class="form-check-input" id="zone_enabled" name="enabled" value="1"<{if $zone.enabled}> checked<{/if}>>
        <label class="form-check-label" for="zone_enabled"><{$smarty.const._AM_NKFISH_TAB_ZONE_ENABLED}></label>
    </div>
    <div class="mb-3 form-check">
        <input type="checkbox" class="form-check-input" id="zone_hidden" name="hidden" value="1"<{if $zone.hidden|default:0}> checked<{/if}> aria-describedby="zone_hidden_help">
        <label class="form-check-label" for="zone_hidden"><{$smarty.const._AM_NKFISH_TAB_ZONE_HIDDEN}></label>
        <div class="form-text" id="zone_hidden_help"><{$smarty.const._AM_NKFISH_TAB_ZONE_HIDDEN_HELP}></div>
    </div>
    <div class="mb-3 form-check">
        <input type="checkbox" class="form-check-input" id="zone_standalone" name="standalone" value="1"<{if $zone.standalone}> checked<{/if}> aria-describedby="zone_standalone_help">
        <label class="form-check-label" for="zone_standalone"><{$smarty.const._AM_NKFISH_TAB_ZONE_STANDALONE}></label>
        <div class="form-text" id="zone_standalone_help"><{$smarty.const._AM_NKFISH_TAB_ZONE_STANDALONE_HELP}></div>
    </div>
    <div class="mb-3">
        <label class="form-label" for="zone_tab_style"><{$smarty.const._AM_NKFISH_TAB_ZONE_TAB_STYLE}></label>
        <select class="form-select w-auto" id="zone_tab_style" name="tab_style">
            <option value="folder"<{if $zone.tab_style == 'folder'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_TABSTYLE_FOLDER}></option>
            <option value="underline"<{if $zone.tab_style == 'underline'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_TABSTYLE_UNDERLINE}></option>
            <option value="topline"<{if $zone.tab_style == 'topline'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_TABSTYLE_TOPLINE}></option>
            <option value="topline_fade"<{if $zone.tab_style == 'topline_fade'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_TABSTYLE_TOPLINE_FADE}></option>
        </select>
    </div>
    <div class="mb-3">
        <label class="form-label" for="zone_tab_color"><{$smarty.const._AM_NKFISH_TAB_ZONE_TAB_COLOR}></label>
        <div class="d-flex align-items-center gap-2">
            <select class="form-select w-auto" id="zone_tab_color" name="tab_color">
                <option value=""<{if $zone.tab_color == ''}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_TABCOLOR_DEFAULT}></option>
                <option value="blue"<{if $zone.tab_color == 'blue'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_TABCOLOR_BLUE}></option>
                <option value="indigo"<{if $zone.tab_color == 'indigo'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_TABCOLOR_INDIGO}></option>
                <option value="purple"<{if $zone.tab_color == 'purple'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_TABCOLOR_PURPLE}></option>
                <option value="magenta"<{if $zone.tab_color == 'magenta'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_TABCOLOR_MAGENTA}></option>
                <option value="red"<{if $zone.tab_color == 'red'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_TABCOLOR_RED}></option>
                <option value="orange"<{if $zone.tab_color == 'orange'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_TABCOLOR_ORANGE}></option>
                <option value="green"<{if $zone.tab_color == 'green'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_TABCOLOR_GREEN}></option>
                <option value="teal"<{if $zone.tab_color == 'teal'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_TABCOLOR_TEAL}></option>
                <option value="slate"<{if $zone.tab_color == 'slate'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_TABCOLOR_SLATE}></option>
                <option value="brown"<{if $zone.tab_color == 'brown'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_TABCOLOR_BROWN}></option>
            </select>
            <span id="zone_tab_color_swatch" class="ntb-swatch<{if $zone.tab_color}> ntb-tabcolor-<{$zone.tab_color|escape}><{/if}>" aria-hidden="true"></span>
        </div>
        <div class="form-text" id="zone_tab_help"><{$smarty.const._AM_NKFISH_TAB_ZONE_TAB_HELP}></div>
    </div>
    <div class="mb-3">
        <label class="form-label" for="zone_pass"><{$smarty.const._AM_NKFISH_TAB_ZONE_PASS}></label>
        <input type="password" class="form-control" id="zone_pass" name="pass" autocomplete="new-password" value="">
        <div class="form-text"><{$smarty.const._AM_NKFISH_TAB_ZONE_PASS_HELP}></div>
    </div>
    <{if $has_pass}>
        <div class="mb-3 form-check">
            <input type="checkbox" class="form-check-input" id="zone_clear" name="clear" value="1">
            <label class="form-check-label" for="zone_clear"><{$smarty.const._AM_NKFISH_TAB_ZONE_CLEAR_PASS}></label>
        </div>
    <{/if}>
    <div class="mb-3">
        <input type="hidden" name="op" value="<{$next_op}>">
        <input type="hidden" name="zone_id" value="<{$zone_id|default:0}>">
        <{$token_form}>
        <button type="submit" class="ntb-btn ntb-btn-primary"><{$smarty.const._AM_NKFISH_TAB_SAVE}></button>
        <a class="ntb-btn ntb-btn-secondary" href="<{$action_file}>"><{$smarty.const._AM_NKFISH_TAB_CANCEL}></a>
    </div>
</form>
<script>
(function () {
    var sel = document.getElementById('zone_tab_color');
    var swatch = document.getElementById('zone_tab_color_swatch');
    if (sel && swatch) {
        sel.addEventListener('change', function () {
            swatch.className = 'ntb-swatch' + (sel.value ? ' ntb-tabcolor-' + sel.value : '');
        });
    }
})();
</script>
