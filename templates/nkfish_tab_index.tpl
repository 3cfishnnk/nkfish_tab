<{$toolbar}>
<{if $now_op}>
    <{include file="db:nkfish_tab_op_`$now_op`.tpl"}>
<{/if}>

<script>
    $(document).ready(function(){
        $('[data-toggle="tooltip"]').tooltip();
    });
</script>
