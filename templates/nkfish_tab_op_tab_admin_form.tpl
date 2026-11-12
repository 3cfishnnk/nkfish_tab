<{* 後台頁籤表單。變數：zone（zone_id, title）、back_url、overview_url、tab（title, sort, enabled, columns）、tab_id、has_pass、errors、next_op、token_form、action_file *}>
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
