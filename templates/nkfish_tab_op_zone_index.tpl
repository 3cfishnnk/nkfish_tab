<{* 專區列表。變數：zones（zone_id, title, description, has_pass） *}>
<div class="ntb-zones">
    <{foreach from=$zones item=z}>
        <a class="ntb-zone-card" href="index.php?op=zone&amp;zone_id=<{$z.zone_id|intval}>">
            <span class="ntb-zone-title"><{$z.title|escape}></span>
            <{if $z.has_pass}><span class="ntb-lock"><span aria-hidden="true">&#128274;</span> <{$smarty.const._MD_NKFISH_TAB_NEED_PASS}></span><{/if}>
            <{if $z.description}><span class="ntb-zone-desc"><{$z.description|escape|nl2br}></span><{/if}>
        </a>
    <{foreachelse}>
        <div class="alert alert-info"><{$smarty.const._MD_NKFISH_TAB_ZONE_LIST_EMPTY}></div>
    <{/foreach}>
</div>
