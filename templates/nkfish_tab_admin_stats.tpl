<{* 後台點擊統計頁（卡片式儀表板）。變數由 admin/stats.php 指派：
   range（start, end, days, notice）、notice（無效區間提示，空字串表示沒有）、zone_id、zones[zone_id,title]、tabs[tab_id,zone_id,title]、
   filters（zone_id, tab_id, type, group, sort, zone_title, tab_title）、presets[key,start,end]、prior（start, end）、
   report（kpi、trend2{points[label,hits,prior_hits,days], svg（Stat::chartPoints）, group}、weekdays[label,hits,pct]、
   zone_cards、tab_rank、tab_cards、notable{growth,decline,zero,zero_total,likes}、items、has_data）。
   趨勢圖是伺服器端算好座標的內嵌 SVG；值得注意的項目用隱藏 radio + label 的純 CSS 分頁；所有標題一律 escape。
   網址參數：$q_date（日期）、$q_scope（專區／頁籤）、$q_type／$q_group／$q_sort 各自組好，連結時依需要換掉其中一段 *}>
<{function name=ntbStatsChg c=null}><{strip}>
    <{if $c.dir == 'up'}><span class="ntb-stats-chg is-up">▲<{$c.pct}>%</span>
    <{elseif $c.dir == 'down'}><span class="ntb-stats-chg is-down">▼<{$c.pct}>%</span>
    <{elseif $c.dir == 'flat'}><span class="ntb-stats-chg is-flat">0%</span>
    <{elseif $c.dir == 'new'}><span class="ntb-stats-chg is-new"><{$smarty.const._AM_NKFISH_TAB_STATS_CHANGE_NEW}></span>
    <{else}><span class="ntb-stats-chg is-none"><{$smarty.const._AM_NKFISH_TAB_STATS_CHANGE_NONE}></span>
    <{/if}>
<{/strip}><{/function}>
<{assign var=q_date value="start=`$range.start|escape:'url'`&amp;end=`$range.end|escape:'url'`"}>
<{assign var=q_scope value="zone_id=`$filters.zone_id|string_format:'%d'`&amp;tab_id=`$filters.tab_id|string_format:'%d'`"}>
<{assign var=q_type value="type=`$filters.type|escape:'url'`"}>
<{assign var=q_group value="group=`$filters.group|escape:'url'`"}>
<{assign var=q_sort value="sort=`$filters.sort|escape:'url'`"}>
<div class="container-fluid ntb-stats">
    <header class="ntb-stats-head">
        <h3 class="ntb-stats-h1"><{$smarty.const._AM_NKFISH_TAB_STATS_TITLE}></h3>
        <p class="ntb-muted ntb-stats-note"><{$smarty.const._AM_NKFISH_TAB_STATS_NOTE}></p>
    </header>
    <{if $notice}>
        <div class="alert alert-warning ntb-stats-notice" role="alert"><{$notice|escape}></div>
    <{/if}>

    <{* ---- 篩選列 ---- *}>
    <section class="ntb-stats-filter">
        <form action="stats.php" method="get" id="ntb-stats-form" class="ntb-stats-form">
            <div class="ntb-stats-field">
                <label for="ntb-stats-start"><{$smarty.const._AM_NKFISH_TAB_STATS_START}></label>
                <input type="date" name="start" id="ntb-stats-start" class="ntb-stats-input" value="<{$range.start|escape}>">
            </div>
            <div class="ntb-stats-field">
                <label for="ntb-stats-end"><{$smarty.const._AM_NKFISH_TAB_STATS_END}></label>
                <input type="date" name="end" id="ntb-stats-end" class="ntb-stats-input" value="<{$range.end|escape}>">
            </div>
            <div class="ntb-stats-field">
                <label for="ntb-stats-zone"><{$smarty.const._AM_NKFISH_TAB_STATS_ZONE}></label>
                <select name="zone_id" id="ntb-stats-zone" class="ntb-stats-input">
                    <option value="0"<{if !$filters.zone_id}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_STATS_ALL_ZONES}></option>
                    <{foreach from=$zones item=z}>
                        <option value="<{$z.zone_id}>"<{if $z.zone_id == $filters.zone_id}> selected<{/if}>><{$z.title|escape}></option>
                    <{/foreach}>
                </select>
            </div>
            <div class="ntb-stats-field">
                <label for="ntb-stats-tab"><{$smarty.const._AM_NKFISH_TAB_STATS_FILTER_TAB}></label>
                <select name="tab_id" id="ntb-stats-tab" class="ntb-stats-input">
                    <option value="0"<{if !$filters.tab_id}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_STATS_ALL_TABS}></option>
                    <{foreach from=$zones item=z}>
                        <{if !$filters.zone_id || $z.zone_id == $filters.zone_id}>
                            <optgroup label="<{$z.title|escape}>">
                            <{foreach from=$tabs item=t}>
                                <{if $t.zone_id == $z.zone_id}>
                                    <option value="<{$t.tab_id}>"<{if $t.tab_id == $filters.tab_id}> selected<{/if}>><{$t.title|escape}></option>
                                <{/if}>
                            <{/foreach}>
                            </optgroup>
                        <{/if}>
                    <{/foreach}>
                </select>
            </div>
            <div class="ntb-stats-field">
                <label for="ntb-stats-type"><{$smarty.const._AM_NKFISH_TAB_STATS_FILTER_TYPE}></label>
                <select name="type" id="ntb-stats-type" class="ntb-stats-input">
                    <option value="all"<{if $filters.type == 'all'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_STATS_TYPE_ALL}></option>
                    <option value="link"<{if $filters.type == 'link'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_STATS_TYPE_LINK}></option>
                    <option value="file"<{if $filters.type == 'file'}> selected<{/if}>><{$smarty.const._AM_NKFISH_TAB_STATS_TYPE_FILE}></option>
                </select>
            </div>
            <input type="hidden" name="group" value="<{$filters.group|escape}>">
            <input type="hidden" name="sort" value="<{$filters.sort|escape}>">
            <div class="ntb-stats-field ntb-stats-field-submit">
                <button type="submit" class="ntb-stats-submit"><{$smarty.const._AM_NKFISH_TAB_STATS_SUBMIT}></button>
            </div>
        </form>
        <nav class="ntb-stats-presets" aria-label="<{$smarty.const._AM_NKFISH_TAB_STATS_START}>">
            <{foreach from=$presets item=p}>
                <a class="ntb-stats-chip<{if $p.start == $range.start && $p.end == $range.end}> is-active<{/if}>" data-preset="<{$p.key|escape}>"
                   href="stats.php?start=<{$p.start|escape:'url'}>&amp;end=<{$p.end|escape:'url'}>&amp;<{$q_scope}>&amp;<{$q_type}>&amp;<{$q_group}>&amp;<{$q_sort}>"><{if $p.key == 'today'}><{$smarty.const._AM_NKFISH_TAB_STATS_PRESET_TODAY}><{elseif $p.key == 'd7'}><{$smarty.const._AM_NKFISH_TAB_STATS_PRESET_D7}><{elseif $p.key == 'd30'}><{$smarty.const._AM_NKFISH_TAB_STATS_PRESET_D30}><{else}><{$smarty.const._AM_NKFISH_TAB_STATS_PRESET_SEMESTER}><{/if}></a>
            <{/foreach}>
        </nav>
        <{if $filters.type != 'all'}><p class="ntb-stats-typenote"><{$smarty.const._AM_NKFISH_TAB_STATS_TYPE_NOTE}></p><{/if}>
    </section>

    <{* ---- 層級路徑與期間 ---- *}>
    <div class="ntb-stats-context">
        <nav class="ntb-stats-path" aria-label="<{$smarty.const._AM_NKFISH_TAB_STATS_PATH_ROOT}>">
            <{if $filters.zone_id}>
                <a href="stats.php?<{$q_date}>&amp;<{$q_type}>&amp;<{$q_group}>&amp;<{$q_sort}>"><{$smarty.const._AM_NKFISH_TAB_STATS_PATH_ROOT}></a>
                <span class="ntb-stats-sep" aria-hidden="true">›</span>
                <{if $filters.tab_id}>
                    <a href="stats.php?<{$q_date}>&amp;zone_id=<{$filters.zone_id|string_format:'%d'}>&amp;<{$q_type}>&amp;<{$q_group}>&amp;<{$q_sort}>"><{$filters.zone_title|escape}></a>
                    <span class="ntb-stats-sep" aria-hidden="true">›</span>
                    <span aria-current="page"><{$filters.tab_title|escape}></span>
                <{else}>
                    <span aria-current="page"><{$filters.zone_title|escape}></span>
                <{/if}>
            <{else}>
                <span aria-current="page"><{$smarty.const._AM_NKFISH_TAB_STATS_PATH_ROOT}></span>
            <{/if}>
        </nav>
        <p class="ntb-stats-period">
            <span class="ntb-stats-period-cur"><{$range.start|escape}> ～ <{$range.end|escape}></span>
            <span class="ntb-stats-period-prior"><{$smarty.const._AM_NKFISH_TAB_STATS_TREND_PRIOR}> <{$prior.start|escape}> ～ <{$prior.end|escape}></span>
        </p>
    </div>

    <{if !$report.has_data}>
        <div class="alert alert-info ntb-stats-empty"><{$smarty.const._AM_NKFISH_TAB_STATS_EMPTY}></div>
    <{else}>
        <{assign var=kpi value=$report.kpi}>
        <{* ---- 第一層：總覽卡片 ---- *}>
        <section class="ntb-stats-kpis" aria-label="<{$smarty.const._AM_NKFISH_TAB_STATS_TOTALS}>">
            <div class="ntb-stats-kpi is-primary" data-kpi="item">
                <div class="ntb-stats-kpi-label"><{$smarty.const._AM_NKFISH_TAB_STATS_CARD_ITEM}></div>
                <div class="ntb-stats-kpi-value"><{$kpi.item.value|number_format}></div>
                <div class="ntb-stats-kpi-foot"><{call name=ntbStatsChg c=$kpi.item.change}><span class="ntb-stats-kpi-vs"><{$smarty.const._AM_NKFISH_TAB_STATS_VS_PRIOR}></span></div>
            </div>
            <div class="ntb-stats-kpi" data-kpi="zone">
                <div class="ntb-stats-kpi-label"><{$smarty.const._AM_NKFISH_TAB_STATS_CARD_ZONE}></div>
                <div class="ntb-stats-kpi-value"><{$kpi.zone.value|number_format}></div>
                <div class="ntb-stats-kpi-foot"><{call name=ntbStatsChg c=$kpi.zone.change}><span class="ntb-stats-kpi-vs"><{$smarty.const._AM_NKFISH_TAB_STATS_VS_PRIOR}></span></div>
            </div>
            <div class="ntb-stats-kpi" data-kpi="tab">
                <div class="ntb-stats-kpi-label"><{$smarty.const._AM_NKFISH_TAB_STATS_CARD_TAB}></div>
                <div class="ntb-stats-kpi-value"><{$kpi.tab.value|number_format}></div>
                <div class="ntb-stats-kpi-foot"><{call name=ntbStatsChg c=$kpi.tab.change}><span class="ntb-stats-kpi-vs"><{$smarty.const._AM_NKFISH_TAB_STATS_VS_PRIOR}></span></div>
            </div>
            <div class="ntb-stats-kpi" data-kpi="avg">
                <div class="ntb-stats-kpi-label"><{$smarty.const._AM_NKFISH_TAB_STATS_CARD_AVG}></div>
                <div class="ntb-stats-kpi-value"><{$kpi.avg.value|number_format:1}></div>
                <div class="ntb-stats-kpi-foot"><{call name=ntbStatsChg c=$kpi.avg.change}><span class="ntb-stats-kpi-vs"><{$smarty.const._AM_NKFISH_TAB_STATS_VS_PRIOR}></span></div>
            </div>
            <div class="ntb-stats-kpi" data-kpi="busiest">
                <div class="ntb-stats-kpi-label"><{$smarty.const._AM_NKFISH_TAB_STATS_CARD_BUSIEST}></div>
                <{if $kpi.busiest}>
                    <div class="ntb-stats-kpi-value is-date"><{$kpi.busiest.date|escape}><small>（<{$kpi.busiest.weekday|escape}>）</small></div>
                    <div class="ntb-stats-kpi-foot"><span class="ntb-stats-kpi-sub"><{$kpi.busiest.hits|number_format}> <{$smarty.const._AM_NKFISH_TAB_STATS_TIP_UNIT}></span></div>
                <{else}>
                    <div class="ntb-stats-kpi-value is-dim"><{$smarty.const._AM_NKFISH_TAB_STATS_CHANGE_NONE}></div>
                <{/if}>
            </div>
            <div class="ntb-stats-kpi" data-kpi="clicked">
                <div class="ntb-stats-kpi-label"><{$smarty.const._AM_NKFISH_TAB_STATS_CARD_CLICKED}></div>
                <div class="ntb-stats-kpi-value"><{$kpi.clicked_items|number_format}><small> / <{$kpi.enabled_items|number_format}></small></div>
                <div class="ntb-stats-kpi-foot"><span class="ntb-stats-meter" aria-hidden="true"><span style="width:<{if $kpi.enabled_items > 0}><{($kpi.clicked_items*100/$kpi.enabled_items)|string_format:'%d'}><{else}>0<{/if}>%"></span></span></div>
            </div>
            <div class="ntb-stats-kpi<{if $kpi.zero_items > 0}> is-warn<{/if}>" data-kpi="zero">
                <div class="ntb-stats-kpi-label"><{$smarty.const._AM_NKFISH_TAB_STATS_CARD_ZERO}></div>
                <div class="ntb-stats-kpi-value"><{$kpi.zero_items|number_format}></div>
                <{if $kpi.zero_items > 0}><div class="ntb-stats-kpi-foot"><label for="ntb-stats-nt-zero" class="ntb-stats-kpi-link"><{$smarty.const._AM_NKFISH_TAB_STATS_CARD_ZERO_LINK}> →</label></div><{/if}>
            </div>
        </section>

        <{* ---- 第二層：趨勢與星期分布 ---- *}>
        <{assign var=svg value=$report.trend2.svg}>
        <{assign var=pts value=$report.trend2.points}>
        <div class="ntb-stats-row">
            <section class="ntb-stats-card ntb-stats-trend">
                <div class="ntb-stats-card-head">
                    <h4 class="ntb-stats-h2"><{$smarty.const._AM_NKFISH_TAB_STATS_TREND_TITLE}></h4>
                    <nav class="ntb-stats-seg ntb-stats-groups">
                        <{foreach from=['day','week','month'] item=g}>
                            <a href="stats.php?<{$q_date}>&amp;<{$q_scope}>&amp;<{$q_type}>&amp;group=<{$g}>&amp;<{$q_sort}>" data-group="<{$g}>"<{if $filters.group == $g}> class="is-active" aria-current="true"<{/if}>><{if $g == 'day'}><{$smarty.const._AM_NKFISH_TAB_STATS_GROUP_DAY}><{elseif $g == 'week'}><{$smarty.const._AM_NKFISH_TAB_STATS_GROUP_WEEK}><{else}><{$smarty.const._AM_NKFISH_TAB_STATS_GROUP_MONTH}><{/if}></a>
                        <{/foreach}>
                    </nav>
                </div>
                <ul class="ntb-stats-legend">
                    <li class="is-cur"><{$smarty.const._AM_NKFISH_TAB_STATS_COL_CURRENT}></li>
                    <li class="is-prior"><{$smarty.const._AM_NKFISH_TAB_STATS_TREND_PRIOR}></li>
                </ul>
                <div class="ntb-stats-chart">
                    <svg class="ntb-stats-svg" viewBox="0 0 <{$svg.width|string_format:'%d'}> <{$svg.height|string_format:'%d'}>" role="img" aria-label="<{$smarty.const._AM_NKFISH_TAB_STATS_TREND_TITLE}>" focusable="false">
                        <line class="ntb-stats-svg-grid" x1="24" y1="24" x2="<{$svg.width-24}>" y2="24"></line>
                        <text class="ntb-stats-svg-ytick" x="24" y="18"><{$svg.max|number_format}></text>
                        <{if $svg.area}><path class="ntb-stats-svg-area" d="<{$svg.area|escape}>"></path><{/if}>
                        <{if $svg.prior_line}><path class="ntb-stats-svg-prior" d="<{$svg.prior_line|escape}>"></path><{/if}>
                        <{if $svg.line}><path class="ntb-stats-svg-line" d="<{$svg.line|escape}>"></path><{/if}>
                        <line class="ntb-stats-svg-axis" x1="24" y1="<{$svg.axis_y}>" x2="<{$svg.width-24}>" y2="<{$svg.axis_y}>"></line>
                        <{foreach from=$svg.dots item=dot}>
                            <circle class="ntb-stats-svg-dot" cx="<{$dot.x}>" cy="<{$dot.y}>" r="4"><title><{$dot.tip|escape}></title></circle>
                        <{/foreach}>
                        <{if $pts}>
                            <text class="ntb-stats-svg-xtick" x="24" y="<{$svg.height-4}>"><{$pts[0].label|escape}></text>
                            <{foreach from=$pts item=p name=pl}><{if $smarty.foreach.pl.last && !$smarty.foreach.pl.first}><text class="ntb-stats-svg-xtick is-end" x="<{$svg.width-24}>" y="<{$svg.height-4}>"><{$p.label|escape}></text><{/if}><{/foreach}>
                        <{/if}>
                    </svg>
                </div>
                <details class="ntb-stats-details">
                    <summary><{$smarty.const._AM_NKFISH_TAB_STATS_TREND_TABLE}></summary>
                    <div class="ntb-stats-tablewrap">
                        <table class="ntb-stats-table ntb-stats-trendtable">
                            <thead><tr><th><{$smarty.const._AM_NKFISH_TAB_STATS_DATE}></th><th class="is-num"><{$smarty.const._AM_NKFISH_TAB_STATS_COL_CURRENT}></th><th class="is-num"><{$smarty.const._AM_NKFISH_TAB_STATS_COL_PRIOR}></th></tr></thead>
                            <tbody>
                                <{foreach from=$pts item=p}>
                                    <tr><td><{$p.label|escape}></td><td class="is-num"><{$p.hits|number_format}></td><td class="is-num"><{$p.prior_hits|number_format}></td></tr>
                                <{/foreach}>
                            </tbody>
                        </table>
                    </div>
                </details>
            </section>

            <section class="ntb-stats-card ntb-stats-weekdays">
                <div class="ntb-stats-card-head"><h4 class="ntb-stats-h2"><{$smarty.const._AM_NKFISH_TAB_STATS_WEEKDAY_TITLE}></h4></div>
                <ol class="ntb-stats-wlist">
                    <{foreach from=$report.weekdays item=wd}>
                        <li class="ntb-stats-wrow<{if $wd.pct == 100}> is-top<{/if}>">
                            <span class="ntb-stats-wlabel"><{$wd.label|escape}></span>
                            <span class="ntb-stats-wtrack"><span class="ntb-stats-wbar" style="width:<{$wd.pct|string_format:'%d'}>%"></span></span>
                            <span class="ntb-stats-wnum"><{$wd.hits|number_format}></span>
                        </li>
                    <{/foreach}>
                </ol>
            </section>
        </div>

        <{* ---- 第三層：逐層鑽取 ---- *}>
        <{if !$filters.zone_id}>
            <section class="ntb-stats-section ntb-stats-drill ntb-stats-drill-zones">
                <div class="ntb-stats-section-head"><h4 class="ntb-stats-h2"><{$smarty.const._AM_NKFISH_TAB_STATS_DRILL_ZONES}></h4></div>
                <div class="ntb-stats-dgrid">
                    <{foreach from=$report.zone_cards item=zc}>
                        <{if $zc.deleted}><div class="ntb-stats-dcard is-deleted" data-zone-id="<{$zc.id|string_format:'%d'}>"><{else}><a class="ntb-stats-dcard" data-zone-id="<{$zc.id|string_format:'%d'}>" href="stats.php?<{$q_date}>&amp;zone_id=<{$zc.id|string_format:'%d'}>&amp;<{$q_type}>&amp;<{$q_group}>&amp;<{$q_sort}>"><{/if}>
                            <div class="ntb-stats-dcard-title"><{if $zc.deleted}><{$smarty.const._AM_NKFISH_TAB_STATS_DELETED_ZONE}><{else}><{$zc.title|escape}><{/if}></div>
                            <dl class="ntb-stats-dcard-figs">
                                <div><dt><{$smarty.const._AM_NKFISH_TAB_STATS_OPENS}></dt><dd class="ntb-stats-d-opens"><{$zc.opens|number_format}></dd></div>
                                <div><dt><{$smarty.const._AM_NKFISH_TAB_STATS_CLICKS}></dt><dd class="ntb-stats-d-clicks"><{$zc.clicks|number_format}></dd></div>
                            </dl>
                            <div class="ntb-stats-dcard-share">
                                <span class="ntb-stats-meter" aria-hidden="true"><span style="width:<{$zc.share|string_format:'%d'}>%"></span></span>
                                <span class="ntb-stats-d-share" title="<{$smarty.const._AM_NKFISH_TAB_STATS_SHARE}>"><{$zc.share|string_format:'%d'}>%</span>
                                <{call name=ntbStatsChg c=$zc.change}>
                            </div>
                        <{if $zc.deleted}></div><{else}></a><{/if}>
                    <{foreachelse}>
                        <p class="ntb-stats-dash"><{$smarty.const._AM_NKFISH_TAB_STATS_CHANGE_NONE}></p>
                    <{/foreach}>
                </div>
            </section>

            <section class="ntb-stats-card ntb-stats-tabrank">
                <div class="ntb-stats-card-head"><h4 class="ntb-stats-h2"><{$smarty.const._AM_NKFISH_TAB_STATS_TAB_RANK}></h4></div>
                <{assign var=tr_max value=0}>
                <{if $report.tab_rank}><{assign var=tr_max value=$report.tab_rank[0].selects}><{/if}>
                <div class="ntb-stats-tablewrap">
                    <table class="ntb-stats-table ntb-stats-tabs">
                        <thead><tr><th class="is-rank">#</th><th><{$smarty.const._AM_NKFISH_TAB_TAB_TITLE}></th><th><{$smarty.const._AM_NKFISH_TAB_STATS_BELONG_ZONE}></th><th class="is-num"><{$smarty.const._AM_NKFISH_TAB_STATS_SELECTS}></th></tr></thead>
                        <tbody>
                            <{foreach from=$report.tab_rank item=r name=tr}>
                                <tr<{if $r.deleted}> class="ntb-stats-deleted"<{/if}>>
                                    <td class="is-rank"><{$smarty.foreach.tr.iteration}></td>
                                    <td><{if $r.deleted}><{$smarty.const._AM_NKFISH_TAB_STATS_DELETED_TAB}><{else}><{$r.title|escape}><{/if}></td>
                                    <td><{$r.zone_title|escape}></td>
                                    <td class="is-num ntb-stats-hits"><span class="ntb-stats-barcell"><span class="ntb-stats-inbar"><span style="width:<{if $tr_max > 0}><{($r.selects*100/$tr_max)|string_format:'%d'}><{else}>0<{/if}>%"></span></span><span class="ntb-stats-n"><{$r.selects|number_format}></span></span></td>
                                </tr>
                            <{foreachelse}>
                                <tr><td colspan="4" class="ntb-stats-dash"><{$smarty.const._AM_NKFISH_TAB_STATS_CHANGE_NONE}></td></tr>
                            <{/foreach}>
                        </tbody>
                    </table>
                </div>
            </section>
        <{elseif !$filters.tab_id}>
            <section class="ntb-stats-section ntb-stats-drill ntb-stats-drill-tabs">
                <div class="ntb-stats-section-head">
                    <h4 class="ntb-stats-h2"><{$smarty.const._AM_NKFISH_TAB_STATS_DRILL_TABS}></h4>
                    <span class="ntb-stats-hint"><{$smarty.const._AM_NKFISH_TAB_STATS_CLICK_RATE}>＝<{$smarty.const._AM_NKFISH_TAB_STATS_CLICK_RATE_HINT}></span>
                </div>
                <div class="ntb-stats-dgrid">
                    <{foreach from=$report.tab_cards item=tc}>
                        <a class="ntb-stats-dcard" data-tab-id="<{$tc.id|string_format:'%d'}>" href="stats.php?<{$q_date}>&amp;zone_id=<{$filters.zone_id|string_format:'%d'}>&amp;tab_id=<{$tc.id|string_format:'%d'}>&amp;<{$q_type}>&amp;<{$q_group}>&amp;<{$q_sort}>">
                            <div class="ntb-stats-dcard-title"><{$tc.title|escape}></div>
                            <dl class="ntb-stats-dcard-figs">
                                <div><dt><{$smarty.const._AM_NKFISH_TAB_STATS_SELECTS}></dt><dd class="ntb-stats-d-selects"><{$tc.selects|number_format}></dd></div>
                                <div><dt><{$smarty.const._AM_NKFISH_TAB_STATS_CLICKS}></dt><dd class="ntb-stats-d-clicks"><{$tc.clicks|number_format}></dd></div>
                                <div><dt><{$smarty.const._AM_NKFISH_TAB_STATS_CLICK_RATE}></dt><dd class="ntb-stats-d-rate"><{if $tc.rate === null}><{$smarty.const._AM_NKFISH_TAB_STATS_CHANGE_NONE}><{else}><{$tc.rate|string_format:'%d'}>%<{/if}></dd></div>
                            </dl>
                            <div class="ntb-stats-dcard-share"><{call name=ntbStatsChg c=$tc.change}><span class="ntb-stats-kpi-vs"><{$smarty.const._AM_NKFISH_TAB_STATS_VS_PRIOR}></span></div>
                        </a>
                    <{foreachelse}>
                        <p class="ntb-stats-dash"><{$smarty.const._AM_NKFISH_TAB_STATS_CHANGE_NONE}></p>
                    <{/foreach}>
                </div>
            </section>
        <{/if}>

        <{* ---- 第四層：值得注意的項目（純 CSS 分頁：radio 與 .ntb-stats-tabnav、.ntb-stats-panels 為兄弟元素） ---- *}>
        <{assign var=nt value=$report.notable}>
        <section class="ntb-stats-card ntb-stats-notable" id="ntb-stats-notable">
            <div class="ntb-stats-card-head"><h4 class="ntb-stats-h2"><{$smarty.const._AM_NKFISH_TAB_STATS_NOTABLE_TITLE}></h4></div>
            <input type="radio" name="ntb-stats-nt" id="ntb-stats-nt-growth" class="ntb-stats-nt-radio" checked>
            <input type="radio" name="ntb-stats-nt" id="ntb-stats-nt-decline" class="ntb-stats-nt-radio">
            <input type="radio" name="ntb-stats-nt" id="ntb-stats-nt-zero" class="ntb-stats-nt-radio">
            <input type="radio" name="ntb-stats-nt" id="ntb-stats-nt-likes" class="ntb-stats-nt-radio">
            <div class="ntb-stats-tabnav">
                <label for="ntb-stats-nt-growth"><{$smarty.const._AM_NKFISH_TAB_STATS_NOTABLE_GROWTH}><span class="ntb-stats-count"><{$nt.growth|@count}></span></label>
                <label for="ntb-stats-nt-decline"><{$smarty.const._AM_NKFISH_TAB_STATS_NOTABLE_DECLINE}><span class="ntb-stats-count"><{$nt.decline|@count}></span></label>
                <label for="ntb-stats-nt-zero"><{$smarty.const._AM_NKFISH_TAB_STATS_NOTABLE_ZERO}><span class="ntb-stats-count"><{$nt.zero_total|number_format}></span></label>
                <label for="ntb-stats-nt-likes"><{$smarty.const._AM_NKFISH_TAB_STATS_NOTABLE_LIKES}><span class="ntb-stats-count"><{$nt.likes|@count}></span></label>
            </div>
            <div class="ntb-stats-panels">
                <{foreach from=['growth','decline'] item=k}>
                    <div class="ntb-stats-panel ntb-stats-panel-<{$k}>">
                        <h5 class="ntb-stats-panel-title"><{if $k == 'growth'}><{$smarty.const._AM_NKFISH_TAB_STATS_NOTABLE_GROWTH}><{else}><{$smarty.const._AM_NKFISH_TAB_STATS_NOTABLE_DECLINE}><{/if}></h5>
                        <{if $nt[$k]}>
                            <div class="ntb-stats-tablewrap">
                                <table class="ntb-stats-table">
                                    <thead><tr><th><{$smarty.const._AM_NKFISH_TAB_STATS_COL_NAME}></th><th><{$smarty.const._AM_NKFISH_TAB_STATS_BELONG_TAB}></th><th><{$smarty.const._AM_NKFISH_TAB_STATS_BELONG_ZONE}></th><th class="is-num"><{$smarty.const._AM_NKFISH_TAB_STATS_COL_CURRENT}></th><th class="is-num"><{$smarty.const._AM_NKFISH_TAB_STATS_COL_PRIOR}></th><th class="is-num"><{$smarty.const._AM_NKFISH_TAB_STATS_COL_DIFF}></th></tr></thead>
                                    <tbody>
                                        <{foreach from=$nt[$k] item=r}>
                                            <tr><td><{$r.title|escape}></td><td><{$r.tab_title|escape}></td><td><{$r.zone_title|escape}></td><td class="is-num"><{$r.current|number_format}></td><td class="is-num"><{$r.prior|number_format}></td><td class="is-num ntb-stats-diff"><span class="ntb-stats-chg <{if $k == 'growth'}>is-up">▲<{else}>is-down">▼<{/if}><{$r.diff|number_format}></span></td></tr>
                                        <{/foreach}>
                                    </tbody>
                                </table>
                            </div>
                        <{else}>
                            <p class="ntb-stats-dash"><{$smarty.const._AM_NKFISH_TAB_STATS_CHANGE_NONE}></p>
                        <{/if}>
                    </div>
                <{/foreach}>
                <div class="ntb-stats-panel ntb-stats-panel-zero">
                    <h5 class="ntb-stats-panel-title"><{$smarty.const._AM_NKFISH_TAB_STATS_NOTABLE_ZERO}></h5>
                    <p class="ntb-stats-hint ntb-stats-zero-hint"><{$smarty.const._AM_NKFISH_TAB_STATS_NOTABLE_ZERO_HINT}></p>
                    <{if $nt.zero_total > $nt.zero|@count}><p class="ntb-stats-hint ntb-stats-zero-total"><{assign var=zt value=$nt.zero_total|number_format}><{$smarty.const._AM_NKFISH_TAB_STATS_NOTABLE_ZERO_TOTAL|replace:'%d':$zt}></p><{/if}>
                    <{if $nt.zero}>
                        <div class="ntb-stats-tablewrap">
                            <table class="ntb-stats-table">
                                <thead><tr><th><{$smarty.const._AM_NKFISH_TAB_STATS_COL_NAME}></th><th><{$smarty.const._AM_NKFISH_TAB_STATS_BELONG_TAB}></th><th><{$smarty.const._AM_NKFISH_TAB_STATS_BELONG_ZONE}></th><th><{$smarty.const._AM_NKFISH_TAB_STATS_COL_TYPE}></th></tr></thead>
                                <tbody>
                                    <{foreach from=$nt.zero item=r}>
                                        <tr><td><{$r.title|escape}></td><td><{$r.tab_title|escape}></td><td><{$r.zone_title|escape}></td><td><span class="ntb-stats-type is-<{$r.type|escape}>"><{if $r.type == 'file'}><{$smarty.const._AM_NKFISH_TAB_STATS_TYPE_FILE}><{else}><{$smarty.const._AM_NKFISH_TAB_STATS_TYPE_LINK}><{/if}></span></td></tr>
                                    <{/foreach}>
                                </tbody>
                            </table>
                        </div>
                    <{else}>
                        <p class="ntb-stats-dash"><{$smarty.const._AM_NKFISH_TAB_STATS_CHANGE_NONE}></p>
                    <{/if}>
                </div>
                <div class="ntb-stats-panel ntb-stats-panel-likes">
                    <h5 class="ntb-stats-panel-title"><{$smarty.const._AM_NKFISH_TAB_STATS_NOTABLE_LIKES}></h5>
                    <{if $nt.likes}>
                        <div class="ntb-stats-tablewrap">
                            <table class="ntb-stats-table">
                                <thead><tr><th><{$smarty.const._AM_NKFISH_TAB_STATS_COL_NAME}></th><th><{$smarty.const._AM_NKFISH_TAB_STATS_BELONG_TAB}></th><th><{$smarty.const._AM_NKFISH_TAB_STATS_BELONG_ZONE}></th><th class="is-num"><{$smarty.const._AM_NKFISH_TAB_STATS_LIKES}></th><th class="is-num"><{$smarty.const._AM_NKFISH_TAB_STATS_CLICKS}></th></tr></thead>
                                <tbody>
                                    <{foreach from=$nt.likes item=r}>
                                        <tr><td><{$r.title|escape}></td><td><{$r.tab_title|escape}></td><td><{$r.zone_title|escape}></td><td class="is-num ntb-stats-likes"><{$r.likes|number_format}></td><td class="is-num"><{$r.clicks|number_format}></td></tr>
                                    <{/foreach}>
                                </tbody>
                            </table>
                        </div>
                    <{else}>
                        <p class="ntb-stats-dash"><{$smarty.const._AM_NKFISH_TAB_STATS_CHANGE_NONE}></p>
                    <{/if}>
                </div>
            </div>
        </section>

        <{* ---- 項目排行 ---- *}>
        <section class="ntb-stats-card ntb-stats-itemrank">
            <div class="ntb-stats-card-head">
                <h4 class="ntb-stats-h2"><{if $filters.sort == 'likes'}><{$smarty.const._AM_NKFISH_TAB_STATS_ITEM_RANK_LIKES}><{else}><{$smarty.const._AM_NKFISH_TAB_STATS_ITEM_RANK}><{/if}></h4>
                <nav class="ntb-stats-seg ntb-stats-sorts" aria-label="<{$smarty.const._AM_NKFISH_TAB_STATS_SORT_BY}>">
                    <a href="stats.php?<{$q_date}>&amp;<{$q_scope}>&amp;<{$q_type}>&amp;<{$q_group}>&amp;sort=clicks" data-sort="clicks"<{if $filters.sort != 'likes'}> class="is-active" aria-current="true"<{/if}>><{$smarty.const._AM_NKFISH_TAB_STATS_SORT_CLICKS}></a>
                    <a href="stats.php?<{$q_date}>&amp;<{$q_scope}>&amp;<{$q_type}>&amp;<{$q_group}>&amp;sort=likes" data-sort="likes"<{if $filters.sort == 'likes'}> class="is-active" aria-current="true"<{/if}>><{$smarty.const._AM_NKFISH_TAB_STATS_SORT_LIKES}></a>
                </nav>
            </div>
            <div class="ntb-stats-tablewrap">
                <table class="ntb-stats-table ntb-stats-items">
                    <thead><tr><th class="is-rank">#</th><th><{$smarty.const._AM_NKFISH_TAB_ITEM_TITLE}></th><th><{$smarty.const._AM_NKFISH_TAB_STATS_BELONG_TAB}></th><th><{$smarty.const._AM_NKFISH_TAB_STATS_BELONG_ZONE}></th><th class="is-num"><{$smarty.const._AM_NKFISH_TAB_STATS_CLICKS}></th><th class="is-num"><{$smarty.const._AM_NKFISH_TAB_STATS_LIKES}></th></tr></thead>
                    <tbody>
                        <{foreach from=$report.items item=r name=ir}>
                            <tr<{if $r.deleted}> class="ntb-stats-deleted"<{/if}>>
                                <td class="is-rank"><{$smarty.foreach.ir.iteration}></td>
                                <td><{if $r.deleted}><{$smarty.const._AM_NKFISH_TAB_STATS_DELETED_ITEM}><{else}><{$r.title|escape}><{/if}></td>
                                <td><{$r.tab_title|escape}></td>
                                <td><{$r.zone_title|escape}></td>
                                <td class="is-num ntb-stats-hits"><{$r.hits|number_format}></td>
                                <td class="is-num ntb-stats-likes"><{$r.likes|number_format}></td>
                            </tr>
                        <{foreachelse}>
                            <tr><td colspan="6" class="ntb-stats-dash"><{$smarty.const._AM_NKFISH_TAB_STATS_CHANGE_NONE}></td></tr>
                        <{/foreach}>
                    </tbody>
                </table>
            </div>
        </section>
    <{/if}>
</div>
