<{* 後台頁籤表單。變數：zone（zone_id, title）、back_url、overview_url、tab（title, sort, enabled, columns, layout, content_type, html_content）、html_editor_html（編輯器表單元件 HTML）、tab_id、has_pass、errors、next_op、token_form、action_file *}>
<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb mb-0 ntb-ws-crumb">
        <li class="breadcrumb-item"><a href="<{$overview_url}>"><{$smarty.const._AM_NKFISH_TAB_WS_OVERVIEW}></a></li>
        <li class="breadcrumb-item"><a href="<{$back_url|escape}>"><{$zone.title|escape}></a></li>
        <li class="breadcrumb-item active" aria-current="page"><{if $tab_id > 0}><{$smarty.const._AM_NKFISH_TAB_WS_TAB_SETTINGS}><{else}><{$smarty.const._AM_NKFISH_TAB_TAB_ADD}><{/if}></li>
    </ol>
</nav>
<{if $errors}>
    <div class="alert alert-danger">
        <ul class="mb-0">
            <{foreach from=$errors item=e}><li><{$e|escape}></li><{/foreach}>
        </ul>
    </div>
<{/if}>
<form action="<{$action_file}>" method="post" id="tabForm">
    <div class="mb-3">
        <label class="form-label" for="tab_title"><{$smarty.const._AM_NKFISH_TAB_TAB_TITLE}></label>
        <input type="text" class="form-control" id="tab_title" name="title" maxlength="100" required value="<{$tab.title|escape}>">
    </div>
    <fieldset class="mb-3" id="tab_content_type_box">
        <legend class="form-label fs-6"><{$smarty.const._AM_NKFISH_TAB_TAB_CONTENT_TYPE}></legend>
        <div class="form-check form-check-inline">
            <input type="radio" class="form-check-input" id="tab_ct_items" name="content_type" value="items"<{if $tab.content_type != 'html'}> checked<{/if}>>
            <label class="form-check-label" for="tab_ct_items"><{$smarty.const._AM_NKFISH_TAB_TAB_CONTENT_ITEMS}></label>
        </div>
        <div class="form-check form-check-inline">
            <input type="radio" class="form-check-input" id="tab_ct_html" name="content_type" value="html"<{if $tab.content_type == 'html'}> checked<{/if}>>
            <label class="form-check-label" for="tab_ct_html"><{$smarty.const._AM_NKFISH_TAB_TAB_CONTENT_HTML}></label>
        </div>
        <div class="form-text"><{$smarty.const._AM_NKFISH_TAB_TAB_CONTENT_HELP}></div>
    </fieldset>
    <div class="mb-3" id="tab_html_box"<{if $tab.content_type != 'html'}> hidden<{/if}>>
        <{$html_editor_html}>
    </div>
    <script>
    (function () {
        var box = document.getElementById('tab_html_box');
        var radios = document.querySelectorAll('input[name="content_type"]');
        if (!box) { return; }
        function sync() {
            var on = false;
            for (var i = 0; i < radios.length; i++) { if (radios[i].checked && radios[i].value === 'html') { on = true; } }
            box.hidden = !on;
        }
        for (var i = 0; i < radios.length; i++) { radios[i].addEventListener('change', sync); }
        sync();
    })();
    </script>
    <div class="mb-3">
        <label class="form-label" for="tab_sort"><{$smarty.const._AM_NKFISH_TAB_ZONE_SORT}></label>
        <input type="number" class="form-control" id="tab_sort" name="sort" min="0" max="32767" value="<{$tab.sort|default:0}>">
    </div>
    <div class="mb-3">
        <label class="form-label" for="tab_columns"><{$smarty.const._AM_NKFISH_TAB_TAB_COLUMNS}></label>
        <select class="form-select" id="tab_columns" name="columns">
            <{section name=c start=1 loop=7}><option value="<{$smarty.section.c.index}>"<{if $tab.columns == $smarty.section.c.index}> selected<{/if}>><{$smarty.section.c.index}></option><{/section}>
        </select>
        <div class="form-text"><{$smarty.const._AM_NKFISH_TAB_TAB_COLUMNS_HELP}></div>
    </div>
    <div class="mb-3">
        <label class="form-label" for="tab_layout"><{$smarty.const._AM_NKFISH_TAB_TAB_LAYOUT}></label>
        <select class="form-select" id="tab_layout" name="layout" aria-describedby="tab_layout_help">
            <option value="mixed"<{if $tab.layout|default:'mixed' != 'columns'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_TAB_LAYOUT_MIXED}></option>
            <option value="columns"<{if $tab.layout|default:'mixed' == 'columns'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_TAB_LAYOUT_COLUMNS}></option>
        </select>
        <div class="form-text" id="tab_layout_help"><{$smarty.const._AM_NKFISH_TAB_TAB_LAYOUT_HELP}></div>
    </div>
    <div class="mb-3 form-check">
        <input type="checkbox" class="form-check-input" id="tab_enabled" name="enabled" value="1"<{if $tab.enabled}> checked<{/if}>>
        <label class="form-check-label" for="tab_enabled"><{$smarty.const._AM_NKFISH_TAB_ZONE_ENABLED}></label>
    </div>
    <div class="mb-3">
        <label class="form-label" for="tab_pass"><{$smarty.const._AM_NKFISH_TAB_TAB_PASS}></label>
        <input type="password" class="form-control" id="tab_pass" name="pass" autocomplete="new-password" value="">
        <div class="form-text"><{$smarty.const._AM_NKFISH_TAB_TAB_PASS_HELP}></div>
        <{if $has_pass}><div class="form-text"><{$smarty.const._AM_NKFISH_TAB_TAB_PASS_SET}></div><{/if}>
    </div>
    <{if $has_pass}>
        <div class="mb-3 form-check">
            <input type="checkbox" class="form-check-input" id="tab_clear" name="clear" value="1">
            <label class="form-check-label" for="tab_clear"><{$smarty.const._AM_NKFISH_TAB_TAB_CLEAR_PASS}></label>
        </div>
    <{/if}>
    <div class="mb-3">
        <input type="hidden" name="op" value="<{$next_op}>">
        <input type="hidden" name="zone_id" value="<{$zone.zone_id}>">
        <input type="hidden" name="tab_id" value="<{$tab_id|default:0}>">
        <{$token_form}>
        <button type="submit" class="ntb-btn ntb-btn-primary"><{$smarty.const._AM_NKFISH_TAB_SAVE}></button>
        <a class="ntb-btn ntb-btn-secondary" href="<{$back_url|escape}>"><{$smarty.const._AM_NKFISH_TAB_CANCEL}></a>
    </div>
</form>
