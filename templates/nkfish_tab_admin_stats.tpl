<{* 後台點擊統計頁。變數：range（start, end, days）、notice（無效區間提示，空字串表示沒有）、zone_id（0 = 全部專區）、zones（zone_id, title）、
   report（totals{zone,tab,item}、trend[date,zone,tab,item,total,pct（長條寬度百分比）]、trend_max、zones[id,title,deleted,hits]、tabs[id,title,zone_title,deleted,hits]、items[id,title,tab_title,zone_title,deleted,hits,likes]、has_data）。
   伺服器端產生表格與長條（寬度百分比），不用圖表函式庫 *}>
<div class="container-fluid ntb-stats" style="margin-bottom: 30px;">
    <h3><{$smarty.const._AM_NKFISH_TAB_STATS_TITLE}></h3>
    <p class="ntb-muted ntb-stats-note"><{$smarty.const._AM_NKFISH_TAB_STATS_NOTE}></p>
    <{if $notice}>
        <div class="alert alert-warning ntb-stats-notice" role="alert"><{$notice|escape}></div>
    <{/if}>
    <form action="stats.php" method="get" id="ntb-stats-form" class="d-flex flex-wrap align-items-end gap-2 mb-3">
        <div>
            <label for="ntb-stats-start" class="form-label mb-0"><{$smarty.const._AM_NKFISH_TAB_STATS_START}></label>
            <input type="date" name="start" id="ntb-stats-start" class="form-control" value="<{$range.start|escape}>">
        </div>
        <div>
            <label for="ntb-stats-end" class="form-label mb-0"><{$smarty.const._AM_NKFISH_TAB_STATS_END}></label>
            <input type="date" name="end" id="ntb-stats-end" class="form-control" value="<{$range.end|escape}>">
        </div>
        <div>
            <label for="ntb-stats-zone" class="form-label mb-0"><{$smarty.const._AM_NKFISH_TAB_STATS_ZONE}></label>
            <select name="zone_id" id="ntb-stats-zone" class="form-select">
                <option value="0"<{if !$zone_id}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_STATS_ALL_ZONES}></option>
                <{foreach from=$zones item=z}>
                    <option value="<{$z.zone_id}>"<{if $z.zone_id == $zone_id}> selected<{/if}>><{$z.title|escape}></option>
                <{/foreach}>
            </select>
        </div>
        <div>
            <button type="submit" class="ntb-btn ntb-btn-primary"><{$smarty.const._AM_NKFISH_TAB_STATS_SUBMIT}></button>
        </div>
    </form>

    <{if !$report.has_data}>
        <div class="alert alert-info ntb-stats-empty"><{$smarty.const._AM_NKFISH_TAB_STATS_EMPTY}></div>
    <{else}>
        <h4><{$smarty.const._AM_NKFISH_TAB_STATS_TOTALS}></h4>
        <table class="table table-bordered ntb-stats-totals" style="width:auto">
            <tbody>
                <tr><th scope="row"><{$smarty.const._AM_NKFISH_TAB_STATS_TOTAL_ZONE}></th><td class="ntb-stats-total-zone"><{$report.totals.zone}></td></tr>
                <tr><th scope="row"><{$smarty.const._AM_NKFISH_TAB_STATS_TOTAL_TAB}></th><td class="ntb-stats-total-tab"><{$report.totals.tab}></td></tr>
                <tr><th scope="row"><{$smarty.const._AM_NKFISH_TAB_STATS_TOTAL_ITEM}></th><td class="ntb-stats-total-item"><{$report.totals.item}></td></tr>
            </tbody>
        </table>

        <h4><{$smarty.const._AM_NKFISH_TAB_STATS_TREND}></h4>
        <div class="table-responsive">
        <table class="table table-sm table-bordered ntb-stats-trend">
            <thead>
                <tr>
                    <th><{$smarty.const._AM_NKFISH_TAB_STATS_DATE}></th>
                    <th><{$smarty.const._AM_NKFISH_TAB_STATS_TOTAL_ZONE}></th>
                    <th><{$smarty.const._AM_NKFISH_TAB_STATS_TOTAL_TAB}></th>
                    <th><{$smarty.const._AM_NKFISH_TAB_STATS_TOTAL_ITEM}></th>
                    <th><{$smarty.const._AM_NKFISH_TAB_STATS_DAY_TOTAL}></th>
                    <th class="ntb-stats-barcol"></th>
                </tr>
            </thead>
            <tbody>
                <{foreach from=$report.trend item=d}>
                    <tr>
                        <td><{$d.date|escape}></td>
                        <td><{$d.zone}></td>
                        <td><{$d.tab}></td>
                        <td><{$d.item}></td>
                        <td><{$d.total}></td>
                        <td class="ntb-stats-barcol"><{if $d.total > 0}><span class="ntb-stats-bar" style="width:<{$d.pct}>%"></span><{/if}></td>
                    </tr>
                <{/foreach}>
            </tbody>
        </table>
        </div>

        <h4><{$smarty.const._AM_NKFISH_TAB_STATS_ZONE_RANK}></h4>
        <div class="table-responsive">
        <table class="table table-striped table-bordered ntb-stats-zones">
            <thead><tr><th><{$smarty.const._AM_NKFISH_TAB_ZONE_TITLE}></th><th><{$smarty.const._AM_NKFISH_TAB_STATS_OPENS}></th></tr></thead>
            <tbody>
                <{foreach from=$report.zones item=r}>
                    <tr<{if $r.deleted}> class="ntb-stats-deleted"<{/if}>><td><{if $r.deleted}><{$smarty.const._AM_NKFISH_TAB_STATS_DELETED_ZONE}><{else}><{$r.title|escape}><{/if}></td><td><{$r.hits}></td></tr>
                <{foreachelse}>
                    <tr><td colspan="2" class="text-center ntb-muted">-</td></tr>
                <{/foreach}>
            </tbody>
        </table>
        </div>

        <h4><{$smarty.const._AM_NKFISH_TAB_STATS_TAB_RANK}></h4>
        <div class="table-responsive">
        <table class="table table-striped table-bordered ntb-stats-tabs">
            <thead><tr><th><{$smarty.const._AM_NKFISH_TAB_TAB_TITLE}></th><th><{$smarty.const._AM_NKFISH_TAB_STATS_BELONG_ZONE}></th><th><{$smarty.const._AM_NKFISH_TAB_STATS_SELECTS}></th></tr></thead>
            <tbody>
                <{foreach from=$report.tabs item=r}>
                    <tr<{if $r.deleted}> class="ntb-stats-deleted"<{/if}>><td><{if $r.deleted}><{$smarty.const._AM_NKFISH_TAB_STATS_DELETED_TAB}><{else}><{$r.title|escape}><{/if}></td><td><{$r.zone_title|escape}></td><td><{$r.hits}></td></tr>
                <{foreachelse}>
                    <tr><td colspan="3" class="text-center ntb-muted">-</td></tr>
                <{/foreach}>
            </tbody>
        </table>
        </div>

        <h4><{$smarty.const._AM_NKFISH_TAB_STATS_ITEM_RANK}></h4>
        <div class="table-responsive">
        <table class="table table-striped table-bordered ntb-stats-items">
            <thead><tr><th><{$smarty.const._AM_NKFISH_TAB_ITEM_TITLE}></th><th><{$smarty.const._AM_NKFISH_TAB_STATS_BELONG_TAB}></th><th><{$smarty.const._AM_NKFISH_TAB_STATS_BELONG_ZONE}></th><th><{$smarty.const._AM_NKFISH_TAB_STATS_CLICKS}></th><th><{$smarty.const._AM_NKFISH_TAB_STATS_LIKES}></th></tr></thead>
            <tbody>
                <{foreach from=$report.items item=r}>
                    <tr<{if $r.deleted}> class="ntb-stats-deleted"<{/if}>><td><{if $r.deleted}><{$smarty.const._AM_NKFISH_TAB_STATS_DELETED_ITEM}><{else}><{$r.title|escape}><{/if}></td><td><{$r.tab_title|escape}></td><td><{$r.zone_title|escape}></td><td class="ntb-stats-hits"><{$r.hits}></td><td class="ntb-stats-likes"><{$r.likes}></td></tr>
                <{foreachelse}>
                    <tr><td colspan="5" class="text-center ntb-muted">-</td></tr>
                <{/foreach}>
            </tbody>
        </table>
        </div>
    <{/if}>
</div>
