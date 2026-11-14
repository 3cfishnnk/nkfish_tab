<{* 後台視覺編排頁。變數：no_zones（1 = 沒有任何專區）、overview_url、zone（zone_id, title, has_pass）、zones（zone_id, title, enabled）、tabs（tab_id, title, enabled, has_pass）、current_tab（沒有頁籤時為空）、preview_html（目前頁籤預覽，已含 ntb-tabs ntbe-preview 外框）、front_url、workspace_url、ajax_url、upload_limit（位元組）、editor_token。
   所有背景請求由 js/editor.js 送到 ajax.php；沒有 JS 時只能看（切換專區按鈕、頁籤連結仍可用） *}>
<{if $no_zones}>
    <div class="alert alert-info" id="ntbe-no-zones"><a href="<{$overview_url|escape}>"><{$smarty.const._AM_NKFISH_TAB_EDITOR_NO_ZONES}></a></div>
<{else}>
<div class="ntbe" id="ntbe-root" data-token="<{$editor_token|escape}>" data-upload-limit="<{$upload_limit|escape}>" data-ajax="<{$ajax_url|escape}>" data-zone-id="<{$zone.zone_id}>" data-tab-id="<{if $current_tab}><{$current_tab.tab_id}><{else}>0<{/if}>" data-editor-url="editor.php" data-msg-busy="<{$smarty.const._AM_NKFISH_TAB_EDITOR_BUSY|escape}>" data-msg-conn-fail="<{$smarty.const._AM_NKFISH_TAB_EDITOR_CONN_FAIL|escape}>" data-msg-refresh="<{$smarty.const._AM_NKFISH_TAB_EDITOR_REFRESH|escape}>" data-msg-tab-added="<{$smarty.const._AM_NKFISH_TAB_EDITOR_TAB_ADDED|escape}>" data-msg-error="<{$smarty.const._AM_NKFISH_TAB_EDITOR_ERR_GENERIC|escape}>" data-msg-close="<{$smarty.const._AM_NKFISH_TAB_EDITOR_CLOSE|escape}>" data-msg-ok="<{$smarty.const._AM_NKFISH_TAB_EDITOR_OK|escape}>" data-msg-cancel="<{$smarty.const._AM_NKFISH_TAB_EDITOR_CANCEL|escape}>" data-msg-delete-title="<{$smarty.const._AM_NKFISH_TAB_EDITOR_DELETE_TITLE|escape}>" data-msg-delete-body="<{$smarty.const._AM_NKFISH_TAB_EDITOR_DELETE_BODY|escape}>" data-msg-delete-ok="<{$smarty.const._AM_NKFISH_TAB_EDITOR_DELETE_OK|escape}>" data-msg-deleted="<{$smarty.const._AM_NKFISH_TAB_EDITOR_DELETED|escape}>" data-msg-order-saved="<{$smarty.const._AM_NKFISH_TAB_EDITOR_ORDER_SAVED|escape}>" data-msg-drag-handle="<{$smarty.const._AM_NKFISH_TAB_EDITOR_DRAG_HANDLE|escape}>" data-msg-panel-saved="<{$smarty.const._AM_NKFISH_TAB_EDITOR_PANEL_SAVED|escape}>" data-msg-panel-loading="<{$smarty.const._AM_NKFISH_TAB_EDITOR_PANEL_LOADING|escape}>" data-msg-thumb-manual="<{$smarty.const._AM_NKFISH_TAB_ITEM_THUMB_MANUAL|escape}>" data-msg-thumb-auto="<{$smarty.const._AM_NKFISH_TAB_ITEM_THUMB_AUTO|escape}>" data-msg-err-title-required="<{$smarty.const._AM_NKFISH_TAB_ERR_ITEM_TITLE_REQUIRED|escape}>" data-msg-err-title-too-long="<{$smarty.const._AM_NKFISH_TAB_ERR_ITEM_TITLE_TOO_LONG|escape}>" data-msg-err-type-invalid="<{$smarty.const._AM_NKFISH_TAB_ERR_ITEM_TYPE|escape}>" data-msg-err-url-invalid="<{$smarty.const._AM_NKFISH_TAB_ERR_URL_INVALID|escape}>" data-msg-err-style-invalid="<{$smarty.const._AM_NKFISH_TAB_ERR_STYLE_INVALID|escape}>" data-msg-err-color-invalid="<{$smarty.const._AM_NKFISH_TAB_ERR_COLOR_INVALID|escape}>" data-msg-err-recommender-too-long="<{$smarty.const._AM_NKFISH_TAB_ERR_RECOMMENDER_TOO_LONG|escape}>" data-msg-err-file-required="<{$smarty.const._AM_NKFISH_TAB_ERR_FILE_REQUIRED|escape}>" data-msg-err-file-type="<{$smarty.const._AM_NKFISH_TAB_ERR_FILE_TYPE|escape}>" data-msg-err-file-size="<{$smarty.const._AM_NKFISH_TAB_ERR_FILE_SIZE|escape}>" data-msg-err-file-upload="<{$smarty.const._AM_NKFISH_TAB_ERR_FILE_UPLOAD|escape}>" data-msg-err-file-dir="<{$smarty.const._AM_NKFISH_TAB_ERR_FILE_DIR|escape}>" data-msg-err-file-move="<{$smarty.const._AM_NKFISH_TAB_ERR_FILE_MOVE|escape}>" data-msg-err-thumb-type="<{$smarty.const._AM_NKFISH_TAB_ERR_THUMB_TYPE|escape}>" data-msg-err-thumb-size="<{$smarty.const._AM_NKFISH_TAB_ERR_THUMB_SIZE|escape}>" data-msg-err-thumb-upload="<{$smarty.const._AM_NKFISH_TAB_ERR_THUMB_UPLOAD|escape}>" data-msg-err-db-error="<{$smarty.const._AM_NKFISH_TAB_ERR_DB|escape}>" data-msg-err-not-found="<{$smarty.const._AM_NKFISH_TAB_ERR_NOT_FOUND|escape}>" data-msg-err-order-mismatch="<{$smarty.const._AM_NKFISH_TAB_ERR_ORDER_MISMATCH|escape}>" data-msg-err-unknown-op="<{$smarty.const._AM_NKFISH_TAB_ERR_UNKNOWN_OP|escape}>" data-msg-err-post-only="<{$smarty.const._AM_NKFISH_TAB_ERR_POST_ONLY|escape}>" data-msg-err-token="<{$smarty.const._AM_NKFISH_TAB_ERR_AJAX_TOKEN|escape}>" data-msg-err-no-permission="<{$smarty.const._AM_NKFISH_TAB_ERR_NO_PERMISSION|escape}>" data-msg-err-too-many-lines="<{$smarty.const._AM_NKFISH_TAB_ERR_TOO_MANY_LINES|escape}>" data-msg-err-tab-title-required="<{$smarty.const._AM_NKFISH_TAB_ERR_TAB_TITLE_REQUIRED|escape}>" data-msg-err-tab-title-too-long="<{$smarty.const._AM_NKFISH_TAB_ERR_TAB_TITLE_TOO_LONG|escape}>" data-msg-err-tab-columns-invalid="<{$smarty.const._AM_NKFISH_TAB_ERR_TAB_COLUMNS_INVALID|escape}>" data-msg-err-zone-not-found="<{$smarty.const._AM_NKFISH_TAB_ERR_ZONE_NOT_FOUND|escape}>" data-msg-err-tab-not-found="<{$smarty.const._AM_NKFISH_TAB_ERR_TAB_NOT_FOUND|escape}>" data-msg-batch-empty="<{$smarty.const._AM_NKFISH_TAB_EDITOR_BATCH_EMPTY|escape}>" data-msg-batch-no-tab="<{$smarty.const._AM_NKFISH_TAB_EDITOR_BATCH_NO_TAB|escape}>" data-msg-batch-waiting="<{$smarty.const._AM_NKFISH_TAB_EDITOR_BATCH_WAITING|escape}>" data-msg-batch-running="<{$smarty.const._AM_NKFISH_TAB_EDITOR_BATCH_RUNNING|escape}>" data-msg-batch-created="<{$smarty.const._AM_NKFISH_TAB_EDITOR_BATCH_CREATED|escape}>" data-msg-batch-created-no-thumb="<{$smarty.const._AM_NKFISH_TAB_EDITOR_BATCH_CREATED_NO_THUMB|escape}>" data-msg-batch-failed="<{$smarty.const._AM_NKFISH_TAB_EDITOR_BATCH_FAILED|escape}>" data-msg-batch-invalid="<{$smarty.const._AM_NKFISH_TAB_EDITOR_BATCH_INVALID|escape}>" data-msg-batch-dup-input="<{$smarty.const._AM_NKFISH_TAB_EDITOR_BATCH_DUP_INPUT|escape}>" data-msg-batch-dup-existing="<{$smarty.const._AM_NKFISH_TAB_EDITOR_BATCH_DUP_EXISTING|escape}>" data-msg-batch-over-limit="<{$smarty.const._AM_NKFISH_TAB_EDITOR_BATCH_OVER_LIMIT|escape}>" data-msg-batch-title-long="<{$smarty.const._AM_NKFISH_TAB_EDITOR_BATCH_TITLE_LONG|escape}>" data-msg-add-summary="<{$smarty.const._AM_NKFISH_TAB_EDITOR_ADD_SUMMARY|escape}>" data-msg-upload-running="<{$smarty.const._AM_NKFISH_TAB_EDITOR_UPLOAD_RUNNING|escape}>" data-msg-upload-done="<{$smarty.const._AM_NKFISH_TAB_EDITOR_UPLOAD_DONE|escape}>" data-msg-upload-too-big="<{$smarty.const._AM_NKFISH_TAB_EDITOR_UPLOAD_TOO_BIG|escape}>" data-msg-upload-skipped="<{$smarty.const._AM_NKFISH_TAB_EDITOR_UPLOAD_SKIPPED|escape}>" data-msg-err-tab-is-html="<{$smarty.const._AM_NKFISH_TAB_ERR_TAB_IS_HTML|escape}>" data-msg-html-no-file="<{$smarty.const._AM_NKFISH_TAB_EDITOR_HTML_NO_FILE|escape}>">
    <div class="ntbe-topbar d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <form action="editor.php" method="get" id="ntbe-zone-form" class="d-flex align-items-center gap-2 mb-0">
            <label class="mb-0" for="ntbe-zone-select"><{$smarty.const._AM_NKFISH_TAB_EDITOR_ZONE}></label>
            <select name="zone_id" id="ntbe-zone-select" class="form-select" style="width:auto">
                <{foreach from=$zones item=z}>
                    <option value="<{$z.zone_id}>"<{if $z.zone_id == $zone.zone_id}> selected<{/if}>><{$z.title|escape}><{if !$z.enabled}><{$smarty.const._AM_NKFISH_TAB_WS_DISABLED_MARK}><{/if}></option>
                <{/foreach}>
            </select>
            <button type="submit" class="ntb-btn ntb-btn-secondary" id="ntbe-zone-go"><{$smarty.const._AM_NKFISH_TAB_WS_SWITCH_BTN}></button>
        </form>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <a class="ntb-btn ntb-btn-secondary" id="ntbe-front-link" href="<{$front_url|escape}>" target="_blank" rel="noopener"><{$smarty.const._AM_NKFISH_TAB_EDITOR_VIEW_FRONT}></a>
            <a class="ntb-btn ntb-btn-secondary" id="ntbe-classic-link" href="<{$workspace_url|escape}>"><{$smarty.const._AM_NKFISH_TAB_EDITOR_CLASSIC}></a>
        </div>
    </div>

    <div class="ntbe-layout">
        <nav class="ntbe-side" id="ntbe-side" aria-label="<{$smarty.const._AM_NKFISH_TAB_EDITOR_TABS|escape}>">
            <h4 class="ntbe-side-h"><{$smarty.const._AM_NKFISH_TAB_EDITOR_TABS}></h4>
            <ul class="ntbe-tablist" id="ntbe-tablist">
                <{foreach from=$tabs item=t}>
                    <li class="ntbe-tab<{if $current_tab && $t.tab_id == $current_tab.tab_id}> is-current<{/if}><{if !$t.enabled}> ntbe-off<{/if}>" data-tab-id="<{$t.tab_id}>" data-content-type="<{if $t.content_type|default:'items' == 'html'}>html<{else}>items<{/if}>">
                        <a class="ntbe-tab-link" href="editor.php?zone_id=<{$zone.zone_id}>&amp;tab_id=<{$t.tab_id}>"<{if $current_tab && $t.tab_id == $current_tab.tab_id}> aria-current="true"<{/if}>><span class="ntbe-tab-title"><{$t.title|escape}></span><{if $t.content_type|default:'items' == 'html'}> <span class="ntbe-html-badge"><{$smarty.const._AM_NKFISH_TAB_EDITOR_HTML_BADGE}></span><{/if}><{if $t.has_pass}> <span class="ntb-lock" title="<{$smarty.const._AM_NKFISH_TAB_ZONE_HAS_PASS|escape}>"><span aria-hidden="true">&#128274;</span></span><{/if}><{if !$t.enabled}> <span class="ntbe-off-label">(<{$smarty.const._AM_NKFISH_TAB_EDITOR_DISABLED}>)</span><{/if}></a>
                        <a class="ntbe-tab-gear" href="tab.php?op=tab_edit&amp;tab_id=<{$t.tab_id}>" title="<{$smarty.const._AM_NKFISH_TAB_EDITOR_TAB_SETTINGS|escape}>" aria-label="<{$smarty.const._AM_NKFISH_TAB_EDITOR_TAB_SETTINGS|escape}>"><i class="fa fa-cog" aria-hidden="true"></i></a>
                    </li>
                <{/foreach}>
            </ul>
            <form id="ntbe-quick-form" class="ntbe-quick" action="editor.php" method="post" onsubmit="return false;">
                <label class="form-label" for="ntbe-quick-title"><{$smarty.const._AM_NKFISH_TAB_EDITOR_QUICK_LABEL}></label>
                <div class="input-group">
                    <input type="text" class="form-control" id="ntbe-quick-title" name="title" maxlength="100" autocomplete="off" placeholder="<{$smarty.const._AM_NKFISH_TAB_EDITOR_QUICK_PLACEHOLDER|escape}>">
                    <button type="submit" class="ntb-btn ntb-btn-primary" id="ntbe-quick-btn"><{$smarty.const._AM_NKFISH_TAB_EDITOR_QUICK_BTN}></button>
                </div>
            </form>
            <template id="ntbe-tab-template">
                <li class="ntbe-tab" data-tab-id="" data-content-type="items">
                    <a class="ntbe-tab-link" href=""><span class="ntbe-tab-title"></span></a>
                    <a class="ntbe-tab-gear" href="" data-href-base="tab.php?op=tab_edit&amp;tab_id=" title="<{$smarty.const._AM_NKFISH_TAB_EDITOR_TAB_SETTINGS|escape}>" aria-label="<{$smarty.const._AM_NKFISH_TAB_EDITOR_TAB_SETTINGS|escape}>"><i class="fa fa-cog" aria-hidden="true"></i></a>
                </li>
            </template>
        </nav>

        <main class="ntbe-main" id="ntbe-main">
            <div class="ntbe-toolbar" id="ntbe-toolbar"<{if $current_tab && $current_tab.content_type|default:'items' == 'html'}> hidden<{/if}>>
                <button type="button" class="ntbe-btn ntbe-btn-outline ntbe-btn-sm" id="ntbe-batch-open" aria-expanded="false" aria-controls="ntbe-batch"<{if $current_tab && $current_tab.content_type|default:'items' == 'html'}> hidden<{/if}>><i class="fa fa-link" aria-hidden="true"></i> <{$smarty.const._AM_NKFISH_TAB_EDITOR_BATCH_OPEN}></button>
            </div>
            <section class="ntbe-batch" id="ntbe-batch" hidden>
                <form id="ntbe-batch-form" action="editor.php" method="post" onsubmit="return false;">
                    <label class="form-label" for="ntbe-batch-text"><{$smarty.const._AM_NKFISH_TAB_EDITOR_BATCH_LABEL}></label>
                    <textarea id="ntbe-batch-text" class="form-control" rows="6" placeholder="<{$smarty.const._AM_NKFISH_TAB_EDITOR_BATCH_PLACEHOLDER|escape}>"></textarea>
                    <div class="ntbe-batch-opts">
                        <div class="ntbe-batch-opt">
                            <label for="ntbe-batch-style"><{$smarty.const._AM_NKFISH_TAB_ITEM_STYLE}></label>
                            <select id="ntbe-batch-style" class="form-select">
                                <{foreach from=$batch_styles item=o}>
                                    <option value="<{$o.value|escape}>"<{if $o.value == 'button'}> selected<{/if}>><{$o.label|escape}></option>
                                <{/foreach}>
                            </select>
                        </div>
                        <div class="ntbe-batch-opt">
                            <label for="ntbe-batch-color"><{$smarty.const._AM_NKFISH_TAB_ITEM_COLOR}></label>
                            <select id="ntbe-batch-color" class="form-select">
                                <option value="random" selected><{$smarty.const._AM_NKFISH_TAB_EDITOR_BATCH_COLOR_RANDOM}></option>
                                <{foreach from=$batch_colors item=o}>
                                    <option value="<{$o.value|escape}>"><{$o.label|escape}></option>
                                <{/foreach}>
                            </select>
                        </div>
                    </div>
                    <div class="ntbe-batch-actions">
                        <button type="submit" class="ntbe-btn ntbe-btn-primary ntbe-btn-sm" id="ntbe-batch-go"><{$smarty.const._AM_NKFISH_TAB_EDITOR_BATCH_CREATE}></button>
                        <button type="button" class="ntbe-btn ntbe-btn-outline ntbe-btn-sm" id="ntbe-batch-close"><{$smarty.const._AM_NKFISH_TAB_EDITOR_CLOSE}></button>
                    </div>
                </form>
                <ul class="ntbe-results" id="ntbe-batch-results" role="status" aria-live="polite" aria-label="<{$smarty.const._AM_NKFISH_TAB_EDITOR_BATCH_RESULTS|escape}>"></ul>
            </section>
            <div class="ntbe-drop-hint" id="ntbe-drop-hint" aria-hidden="true" hidden><i class="fa fa-upload" aria-hidden="true"></i> <{$smarty.const._AM_NKFISH_TAB_EDITOR_DROP_HINT}></div>
            <ul class="ntbe-results ntbe-upload" id="ntbe-upload-results" role="status" aria-live="polite" aria-label="<{$smarty.const._AM_NKFISH_TAB_EDITOR_UPLOAD_RESULTS|escape}>"></ul>
            <div id="ntbe-preview-area" class="ntbe-preview-area"><{if $current_tab}><{$preview_html}><{else}><div class="ntbe-empty" id="ntbe-empty"><p class="ntbe-empty-title"><{$smarty.const._AM_NKFISH_TAB_EDITOR_EMPTY}></p><p class="ntbe-empty-hint"><{$smarty.const._AM_NKFISH_TAB_EDITOR_EMPTY_HINT}></p></div><{/if}></div>
        </main>

        <aside class="ntbe-panel" id="ntbe-panel" hidden aria-labelledby="ntbe-panel-title"></aside>
        <{* 編輯面板內容樣板：js/editor.js 在點項目時複製進 #ntbe-panel，欄位名稱與 admin/item.php 表單相同 *}>
        <template id="ntbe-panel-template">
            <div class="ntbe-panel-head">
                <h3 class="ntbe-panel-title" id="ntbe-panel-title" tabindex="-1"><{$smarty.const._AM_NKFISH_TAB_EDITOR_PANEL}></h3>
                <button type="button" class="ntbe-panel-close" data-act="close" aria-label="<{$smarty.const._AM_NKFISH_TAB_EDITOR_PANEL_CLOSE|escape}>"><i class="fa fa-times" aria-hidden="true"></i></button>
            </div>
            <p class="ntbe-panel-loading" role="status"><{$smarty.const._AM_NKFISH_TAB_EDITOR_PANEL_LOADING}></p>
            <form class="ntbe-panel-form" novalidate hidden>
                <p class="ntbe-panel-hint"><{$smarty.const._AM_NKFISH_TAB_EDITOR_PREVIEW_HINT}></p>
                <div class="ntbe-form-error" role="alert" hidden></div>
                <div class="ntbe-field" data-field="title">
                    <label for="ntbe-f-title"><{$smarty.const._AM_NKFISH_TAB_ITEM_TITLE}></label>
                    <input type="text" id="ntbe-f-title" name="title" maxlength="200" autocomplete="off">
                    <div class="ntbe-field-error" id="ntbe-f-title-err" hidden></div>
                </div>
                <div class="ntbe-field" data-field="url" data-only="link">
                    <label for="ntbe-f-url"><{$smarty.const._AM_NKFISH_TAB_ITEM_URL}></label>
                    <input type="text" id="ntbe-f-url" name="url" maxlength="1000" placeholder="https://" autocomplete="off">
                    <div class="ntbe-field-error" id="ntbe-f-url-err" hidden></div>
                </div>
                <div class="ntbe-field" data-field="file" data-only="file">
                    <label for="ntbe-f-file"><{$smarty.const._AM_NKFISH_TAB_ITEM_FILE}></label>
                    <div class="ntbe-file-current"><{$smarty.const._AM_NKFISH_TAB_ITEM_CURRENT_FILE}><span class="ntbe-file-name"></span></div>
                    <input type="file" id="ntbe-f-file" name="file">
                    <div class="ntbe-field-hint"><{$smarty.const._AM_NKFISH_TAB_ITEM_FILE_KEEP}></div>
                    <div class="ntbe-field-error" id="ntbe-f-file-err" hidden></div>
                </div>
                <div class="ntbe-field" data-field="description">
                    <label for="ntbe-f-description"><{$smarty.const._AM_NKFISH_TAB_ITEM_DESCRIPTION}></label>
                    <textarea id="ntbe-f-description" name="description" rows="3"></textarea>
                    <div class="ntbe-field-error" id="ntbe-f-description-err" hidden></div>
                </div>
                <div class="ntbe-field" data-field="display_style">
                    <label for="ntbe-f-display_style"><{$smarty.const._AM_NKFISH_TAB_ITEM_STYLE}></label>
                    <select id="ntbe-f-display_style" name="display_style">
                        <option value="text"><{$smarty.const._AM_NKFISH_TAB_ITEM_STYLE_TEXT}></option>
                        <option value="button"><{$smarty.const._AM_NKFISH_TAB_ITEM_STYLE_BUTTON}></option>
                        <option value="card"><{$smarty.const._AM_NKFISH_TAB_ITEM_STYLE_CARD}></option>
                        <option value="image_card"><{$smarty.const._AM_NKFISH_TAB_ITEM_STYLE_IMAGE_CARD}></option>
                        <option value="tile"><{$smarty.const._AM_NKFISH_TAB_ITEM_STYLE_TILE}></option>
                    </select>
                    <div class="ntbe-field-error" id="ntbe-f-display_style-err" hidden></div>
                </div>
                <fieldset class="ntbe-field ntbe-colors" data-field="color">
                    <legend><{$smarty.const._AM_NKFISH_TAB_ITEM_COLOR}></legend>
                    <div class="ntbe-color-list">
                        <label class="ntbe-color"><input type="radio" name="color" value=""><span class="ntbe-swatch" aria-hidden="true"></span><span class="ntbe-color-name"><{$smarty.const._AM_NKFISH_TAB_ITEM_COLOR_DEFAULT}></span></label>
                        <label class="ntbe-color"><input type="radio" name="color" value="blue"><span class="ntbe-swatch ntb-c-blue" aria-hidden="true"></span><span class="ntbe-color-name"><{$smarty.const._AM_NKFISH_TAB_COLOR_BLUE}></span></label>
                        <label class="ntbe-color"><input type="radio" name="color" value="purple"><span class="ntbe-swatch ntb-c-purple" aria-hidden="true"></span><span class="ntbe-color-name"><{$smarty.const._AM_NKFISH_TAB_COLOR_PURPLE}></span></label>
                        <label class="ntbe-color"><input type="radio" name="color" value="pink"><span class="ntbe-swatch ntb-c-pink" aria-hidden="true"></span><span class="ntbe-color-name"><{$smarty.const._AM_NKFISH_TAB_COLOR_PINK}></span></label>
                        <label class="ntbe-color"><input type="radio" name="color" value="red"><span class="ntbe-swatch ntb-c-red" aria-hidden="true"></span><span class="ntbe-color-name"><{$smarty.const._AM_NKFISH_TAB_COLOR_RED}></span></label>
                        <label class="ntbe-color"><input type="radio" name="color" value="orange"><span class="ntbe-swatch ntb-c-orange" aria-hidden="true"></span><span class="ntbe-color-name"><{$smarty.const._AM_NKFISH_TAB_COLOR_ORANGE}></span></label>
                        <label class="ntbe-color"><input type="radio" name="color" value="green"><span class="ntbe-swatch ntb-c-green" aria-hidden="true"></span><span class="ntbe-color-name"><{$smarty.const._AM_NKFISH_TAB_COLOR_GREEN}></span></label>
                        <label class="ntbe-color"><input type="radio" name="color" value="teal"><span class="ntbe-swatch ntb-c-teal" aria-hidden="true"></span><span class="ntbe-color-name"><{$smarty.const._AM_NKFISH_TAB_COLOR_TEAL}></span></label>
                        <label class="ntbe-color"><input type="radio" name="color" value="gray"><span class="ntbe-swatch ntb-c-gray" aria-hidden="true"></span><span class="ntbe-color-name"><{$smarty.const._AM_NKFISH_TAB_COLOR_GRAY}></span></label>
                    </div>
                    <div class="ntbe-field-error" id="ntbe-f-color-err" hidden></div>
                </fieldset>
                <div class="ntbe-field" data-field="recommender">
                    <label for="ntbe-f-recommender"><{$smarty.const._AM_NKFISH_TAB_ITEM_RECOMMENDER}></label>
                    <input type="text" id="ntbe-f-recommender" name="recommender" maxlength="50" autocomplete="off">
                    <div class="ntbe-field-error" id="ntbe-f-recommender-err" hidden></div>
                </div>
                <div class="ntbe-check" data-only="link"><label><input type="checkbox" name="new_window" value="1"> <{$smarty.const._AM_NKFISH_TAB_ITEM_NEW_WINDOW}></label></div>
                <div class="ntbe-check"><label><input type="checkbox" name="enabled" value="1"> <{$smarty.const._AM_NKFISH_TAB_ZONE_ENABLED}></label></div>
                <fieldset class="ntbe-field ntbe-thumb" data-field="thumb_file">
                    <legend><{$smarty.const._AM_NKFISH_TAB_ITEM_THUMB}></legend>
                    <div class="ntbe-thumb-current">
                        <img class="ntbe-thumb-img" alt="<{$smarty.const._AM_NKFISH_TAB_EDITOR_THUMB_ALT|escape}>" hidden>
                        <div class="ntbe-thumb-source"></div>
                        <div class="ntbe-thumb-none"><{$smarty.const._AM_NKFISH_TAB_ITEM_THUMB_NONE}></div>
                        <div class="ntbe-thumb-wait" hidden><{$smarty.const._AM_NKFISH_TAB_THUMB_WAITING}></div>
                    </div>
                    <label for="ntbe-f-thumb_file"><{$smarty.const._AM_NKFISH_TAB_ITEM_THUMB_UPLOAD}></label>
                    <input type="file" id="ntbe-f-thumb_file" name="thumb_file" accept="image/jpeg,image/png,image/gif,image/webp">
                    <div class="ntbe-check ntbe-thumb-remove"><label><input type="checkbox" name="thumb_remove" value="1"> <{$smarty.const._AM_NKFISH_TAB_ITEM_THUMB_REMOVE}></label></div>
                    <div class="ntbe-check" data-only="link"><label><input type="checkbox" name="thumb_recapture" value="1"> <{$smarty.const._AM_NKFISH_TAB_ITEM_THUMB_RECAPTURE}></label></div>
                    <div class="ntbe-field-error" id="ntbe-f-thumb_file-err" hidden></div>
                </fieldset>
                <div class="ntbe-move">
                    <button type="button" class="ntbe-btn ntbe-btn-outline ntbe-btn-sm" data-act="move-up"><i class="fa fa-arrow-up" aria-hidden="true"></i> <{$smarty.const._AM_NKFISH_TAB_EDITOR_MOVE_UP}></button>
                    <button type="button" class="ntbe-btn ntbe-btn-outline ntbe-btn-sm" data-act="move-down"><i class="fa fa-arrow-down" aria-hidden="true"></i> <{$smarty.const._AM_NKFISH_TAB_EDITOR_MOVE_DOWN}></button>
                </div>
                <div class="ntbe-panel-actions">
                    <button type="submit" class="ntbe-btn ntbe-btn-primary" data-act="save"><{$smarty.const._AM_NKFISH_TAB_SAVE}></button>
                    <button type="button" class="ntbe-btn ntbe-btn-outline" data-act="cancel"><{$smarty.const._AM_NKFISH_TAB_CANCEL}></button>
                    <button type="button" class="ntbe-btn ntbe-btn-danger" data-act="delete"><i class="fa fa-trash" aria-hidden="true"></i> <{$smarty.const._AM_NKFISH_TAB_EDITOR_DELETE_OK}></button>
                </div>
            </form>
        </template>
    </div>

    <div class="ntbe-notices" id="ntbe-notices" aria-label="<{$smarty.const._AM_NKFISH_TAB_EDITOR_NOTICES|escape}>"></div>
</div>
<{/if}>
