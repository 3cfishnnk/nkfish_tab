<{* 專區頁籤的項目群組片段（前臺 nkfish_tab_op_zone_show.tpl 與後台視覺編排預覽共用）。變數：groups（Front::layoutGroups 結果：style, items[]；style 為 columns 時是分欄清單，只顯示標題）、columns（欄數，預設 3）、editor（1 = 編排預覽：項目外框加 data-item-id，停用項目加 ntbe-off class 與「已停用」標記；未傳時輸出與前臺相同） *}><{* 類型圖示（內嵌 SVG，裝飾用故 aria-hidden）：link／pdf／word／excel／ppt／image／archive／其他 *}><{function name=ntbicon kind=''}><svg class="ntb-icon" viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><{if $kind == 'link'}><path d="M10 14a4.5 4.5 0 0 0 6.4 0l3-3a4.5 4.5 0 0 0-6.4-6.4l-1 1M14 10a4.5 4.5 0 0 0-6.4 0l-3 3a4.5 4.5 0 0 0 6.4 6.4l1-1"/><{else}><path d="M14 2H6.5A1.5 1.5 0 0 0 5 3.5v17A1.5 1.5 0 0 0 6.5 22h11a1.5 1.5 0 0 0 1.5-1.5V7zM14 2v5h5"/><{if $kind == 'pdf'}><path d="M8 17c2-1 3-4 3.5-7 .5 3 2 5 4.5 5.500"/><{elseif $kind == 'word'}><path d="M8 12l1.500 5 2.500-5 2.500 5 1.500-5"/><{elseif $kind == 'excel'}><path d="M8 11l6 7M14 11l-6 7"/><{elseif $kind == 'ppt'}><path d="M9 18v-7h3.500a2 2 0 0 1 0 4H9"/><{elseif $kind == 'image'}><path d="M8 18l3-4 2 2.500 2-3 2 4.5z"/><{elseif $kind == 'archive'}><path d="M11 9v2M13 11v2M11 13v2M13 15v3"/><{else}><path d="M8 13h8M8 17h5"/><{/if}><{/if}></svg><{/function}><{foreach from=$groups item=g}>
                <{if $g.style == 'text'}>
                <ul class="ntb-items">
                    <{foreach from=$g.items item=i}>
                        <li class="ntb-item ntb-item-<{$i.type|escape}><{if $editor|default:0 && !$i.enabled}> ntbe-off<{/if}>"<{if $editor|default:0}> data-item-id="<{$i.item_id}>"<{/if}>>
                            <{if $i.type == 'file'}>
                                <a class="ntb-item-link" href="<{$i.download_url|escape}>"><{$i.title|escape}></a>
                            <{elseif $i.url}>
                                <a class="ntb-item-link" href="<{$i.url|escape}>"<{if !($editor|default:0) && $i.type == 'link'}> data-hit-item="<{$i.item_id}>"<{/if}><{if $i.new_window}> target="_blank" rel="noopener noreferrer"<{/if}>><{$i.title|escape}></a>
                            <{else}>
                                <span class="ntb-item-link"><{$i.title|escape}></span>
                            <{/if}><{if $editor|default:0 && !$i.enabled}> <span class="ntbe-off-label"><{$smarty.const._MD_NKFISH_TAB_EDITOR_OFF_LABEL}></span><{/if}>
                        </li>
                    <{/foreach}>
                </ul>
                <{elseif $g.style == 'columns'}>
                <ul class="ntb-collist ntb-cols-<{$columns|default:3|escape}>">
                    <{foreach from=$g.items item=i}>
                        <li class="ntb-col-item ntb-item-<{$i.type|escape}><{if $editor|default:0 && !$i.enabled}> ntbe-off<{/if}>"<{if $editor|default:0}> data-item-id="<{$i.item_id}>"<{/if}>>
                            <{if $i.is_link}><a class="ntb-col-link" href="<{$i.href|escape}>"<{if !($editor|default:0) && $i.type == 'link'}> data-hit-item="<{$i.item_id}>"<{/if}><{if $i.blank}> target="_blank" rel="noopener noreferrer" title="<{$smarty.const._MD_NKFISH_TAB_NEW_WINDOW_HINT|escape}>"<{/if}>><{$i.title|escape}></a><{else}><span class="ntb-col-text"><{$i.title|escape}></span><{/if}><{if $editor|default:0 && !$i.enabled}> <span class="ntbe-off-label"><{$smarty.const._MD_NKFISH_TAB_EDITOR_OFF_LABEL}></span><{/if}>
                        </li>
                    <{/foreach}>
                </ul>
                <{elseif $g.style == 'tile'}>
                <div class="ntb-tiles">
                    <{foreach from=$g.items item=i}>
                        <{if $i.is_link}><a class="ntb-tile ntb-item-<{$i.type|escape}> ntb-c-<{$i.color|default:'gray'|escape}><{if $editor|default:0 && !$i.enabled}> ntbe-off<{/if}>"<{if $editor|default:0}> data-item-id="<{$i.item_id}>"<{/if}> href="<{$i.href|escape}>"<{if !($editor|default:0) && $i.type == 'link'}> data-hit-item="<{$i.item_id}>"<{/if}><{if $i.blank}> target="_blank" rel="noopener noreferrer"<{/if}>><{else}><span class="ntb-tile ntb-item-<{$i.type|escape}> ntb-c-<{$i.color|default:'gray'|escape}><{if $editor|default:0 && !$i.enabled}> ntbe-off<{/if}>"<{if $editor|default:0}> data-item-id="<{$i.item_id}>"<{/if}>><{/if}>
                            <{if $i.thumb_url}><span class="ntb-thumb"><img src="<{$i.thumb_url|escape}>" alt="" loading="lazy"></span><{else}><span class="ntb-thumb"><{call name=ntbicon kind=$i.file_kind}></span><{/if}>
                            <span class="ntb-tile-title"><{$i.title|escape}><{if $editor|default:0 && !$i.enabled}> <span class="ntbe-off-label"><{$smarty.const._MD_NKFISH_TAB_EDITOR_OFF_LABEL}></span><{/if}></span>
                        <{if $i.is_link}></a><{else}></span><{/if}>
                    <{/foreach}>
                </div>
                <{else}>
                <div class="ntb-grid ntb-grid-<{$g.style|escape}> ntb-cols-<{$columns|default:3|escape}>">
                    <{foreach from=$g.items item=i}>
                        <{if $g.style == 'button'}>
                            <{if $i.is_link}><a class="ntb-bt ntb-item-<{$i.type|escape}> ntb-c-<{$i.color|default:'blue'|escape}><{if $editor|default:0 && !$i.enabled}> ntbe-off<{/if}>"<{if $editor|default:0}> data-item-id="<{$i.item_id}>"<{/if}> href="<{$i.href|escape}>"<{if !($editor|default:0) && $i.type == 'link'}> data-hit-item="<{$i.item_id}>"<{/if}><{if $i.blank}> target="_blank" rel="noopener noreferrer"<{/if}>><{$i.title|escape}><{if $editor|default:0 && !$i.enabled}> <span class="ntbe-off-label"><{$smarty.const._MD_NKFISH_TAB_EDITOR_OFF_LABEL}></span><{/if}></a><{else}><span class="ntb-bt ntb-item-<{$i.type|escape}> ntb-c-<{$i.color|default:'blue'|escape}><{if $editor|default:0 && !$i.enabled}> ntbe-off<{/if}>"<{if $editor|default:0}> data-item-id="<{$i.item_id}>"<{/if}>><{$i.title|escape}><{if $editor|default:0 && !$i.enabled}> <span class="ntbe-off-label"><{$smarty.const._MD_NKFISH_TAB_EDITOR_OFF_LABEL}></span><{/if}></span><{/if}>
                        <{else}>
                            <div class="ntb-card ntb-card-<{$g.style|escape}> ntb-item-<{$i.type|escape}><{if $i.color}> ntb-c-<{$i.color|escape}><{/if}><{if $editor|default:0 && !$i.enabled}> ntbe-off<{/if}>"<{if $editor|default:0}> data-item-id="<{$i.item_id}>"<{/if}>>
                                <{if $g.style == 'image_card'}>
                                    <div class="ntb-thumb"><{if $i.thumb_url}><img src="<{$i.thumb_url|escape}>" alt="" loading="lazy"><{else}><{call name=ntbicon kind=$i.file_kind}><{/if}></div>
                                <{/if}>
                                <div class="ntb-card-body">
                                    <div class="ntb-card-title"><{if $i.is_link}><a class="ntb-item-link ntb-card-link" href="<{$i.href|escape}>"<{if !($editor|default:0) && $i.type == 'link'}> data-hit-item="<{$i.item_id}>"<{/if}><{if $i.blank}> target="_blank" rel="noopener noreferrer"<{/if}>><{$i.title|escape}></a><{else}><span class="ntb-item-link"><{$i.title|escape}></span><{/if}><{if $editor|default:0 && !$i.enabled}> <span class="ntbe-off-label"><{$smarty.const._MD_NKFISH_TAB_EDITOR_OFF_LABEL}></span><{/if}></div>
                                    <{if $i.recommender}><div class="ntb-card-rec"><svg class="ntb-rec-icon" viewBox="0 0 24 24" width="14" height="14" fill="currentColor" aria-hidden="true" focusable="false"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0z"/></svg><{$smarty.const._MD_NKFISH_TAB_RECOMMENDER}><{$i.recommender|escape}></div><{/if}>
                                    <{if $i.description}><div class="ntb-item-desc"><{$i.description|escape|nl2br}></div><{/if}>
                                    <{assign var=ntbLc value=$i.like_count|default:0}>
                                    <div class="ntb-card-foot"><button type="button" class="ntb-like" aria-pressed="<{if $i.liked|default:0}>true<{else}>false<{/if}>"<{if !($editor|default:0)}> data-item-id="<{$i.item_id}>"<{/if}> aria-label="<{if $i.liked|default:0}><{$smarty.const._MD_NKFISH_TAB_UNLIKE_LABEL|replace:'%d':$ntbLc|escape}><{else}><{$smarty.const._MD_NKFISH_TAB_LIKE_LABEL|replace:'%d':$ntbLc|escape}><{/if}>"<{if $editor|default:0}> disabled<{/if}>><svg class="ntb-like-icon" viewBox="0 0 24 24" width="18" height="18" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 21s-7.500-4.600-9.500-9.200C1.200 8.700 3 5 6.500 5c2 0 3.700 1.100 5.500 3.200C13.800 6.100 15.500 5 17.500 5 21 5 22.800 8.700 21.500 11.800 19.500 16.400 12 21 12 21z"/></svg><span class="ntb-like-count"><{$ntbLc|escape}></span></button></div>
                                </div>
                            </div>
                        <{/if}>
                    <{/foreach}>
                </div>
                <{/if}>
                <{/foreach}>