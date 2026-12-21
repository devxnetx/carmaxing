<!DOCTYPE html>
<html lang="bg">
<body style="font-family: sans-serif; color: #111; white-space: pre-wrap;">{{ $bodyText }}
@if($downloadUrl)

Пакетът е по-голям от 15 MB. Изтегли го оттук (връзката е валидна 14 дни):
{{ $downloadUrl }}
@endif
</body>
</html>
