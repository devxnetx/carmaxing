<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
</head>
<body style="font-family: DejaVu Sans, sans-serif; line-height: 1.5; color: #0f172a;">
    <p>{{ __('admin.us_import_overdue', ['time' => $lastImportAt->copy()->timezone('Europe/Sofia')->format('d.m.Y H:i')]) }}</p>
    <p>{{ __('admin.us_import_overdue_effect', ['days' => config('us_auctions.stale_after_days')]) }}</p>
    <p>
        <a href="{{ route('admin.imports.index') }}" style="color: #1d4ed8;">{{ __('admin.nav_imports') }}</a>
    </p>
</body>
</html>
