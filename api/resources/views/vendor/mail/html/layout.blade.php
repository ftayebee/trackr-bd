<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<title>Trackr</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<style>
@media only screen and (max-width: 600px) {
.inner-body {
width: 100% !important;
}

.footer {
width: 100% !important;
}
}

@media only screen and (max-width: 500px) {
.button {
width: 100% !important;
}
.content-cell {
padding: 24px 20px !important;
}
}

/* Dark mode, for clients that honour it (Apple Mail, Outlook for Mac, some webmail). */
@media (prefers-color-scheme: dark) {
body, .wrapper, .body { background-color: #070d1f !important; }
.inner-body { background-color: #0f1a36 !important; border-color: #1c2b51 !important; border-top-color: #a7f101 !important; }
h1, h2, h3, .inner-body p, .inner-body td, .inner-body li { color: #e9eef6 !important; }
.inner-body a:not(.button) { color: #c8f560 !important; }
.subcopy p, .footer p, .table th { color: #8a96aa !important; }
.footer a { color: #c8f560 !important; }
.table td, .table th, .subcopy { border-color: #1c2b51 !important; }
.panel-content { background-color: #142142 !important; }
.panel-content p { color: #dfe7f7 !important; }
}
</style>
{!! $head ?? '' !!}
</head>
<body>

<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="center">
<table class="content" width="100%" cellpadding="0" cellspacing="0" role="presentation">
{!! $header ?? '' !!}

<!-- Email Body -->
<tr>
<td class="body" width="100%" cellpadding="0" cellspacing="0" style="border: hidden !important;">
<table class="inner-body" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation">
<!-- Body content -->
<tr>
<td class="content-cell">
{!! Illuminate\Mail\Markdown::parse($slot) !!}

{!! $subcopy ?? '' !!}
</td>
</tr>
</table>
</td>
</tr>

{!! $footer ?? '' !!}
</table>
</td>
</tr>
</table>
</body>
</html>
