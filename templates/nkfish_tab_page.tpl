<{* 獨立專區頁（完整 HTML 文件，不含網站佈景）。變數：zone、can_view、gate_error、token_html、tabs、active_tab、standalone（同 nkfish_tab_op_zone_show.tpl）、charset、module_css_url、front_js_url *}>
<!doctype html>
<html lang="zh-Hant">
<head>
<meta charset="<{$charset|default:'UTF-8'|escape}>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><{$zone.title|escape}></title>
<link rel="stylesheet" href="<{$module_css_url|escape}>">
</head>
<body class="ntb-standalone">
<main>
<{include file="db:nkfish_tab_op_zone_show.tpl"}>
</main>
<{if $front_js_url|default:''}><script src="<{$front_js_url|escape}>"></script><{/if}>
</body>
</html>
