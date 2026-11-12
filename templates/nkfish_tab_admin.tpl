<div class="container-fluid" style="margin-bottom: 30px;">
    <{if $now_op}>
        <{include file="db:nkfish_tab_op_`$now_op`.tpl"}>
    <{/if}>
</div>

<script>
    $(document).ready(function(){
        $('[data-toggle="tooltip"]').tooltip();
    });
</script>
