<{* 後台專區表單。變數：zone（title, description, sort, enabled, standalone；不含密碼）、zone_id、has_pass、errors、next_op、token_form、action_file *}>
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
        <input type="checkbox" class="form-check-input" id="zone_standalone" name="standalone" value="1"<{if $zone.standalone}> checked<{/if}> aria-describedby="zone_standalone_help">
        <label class="form-check-label" for="zone_standalone"><{$smarty.const._AM_NKFISH_TAB_ZONE_STANDALONE}></label>
        <div class="form-text" id="zone_standalone_help"><{$smarty.const._AM_NKFISH_TAB_ZONE_STANDALONE_HELP}></div>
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
