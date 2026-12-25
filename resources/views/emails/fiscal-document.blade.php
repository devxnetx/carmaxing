<!DOCTYPE html>
<html lang="bg">
<body style="font-family: sans-serif; color: #111;">
    <p>{{ $headline }}</p>
    <p>Документът е прикачен към това писмо.</p>
    @if ($withdrawUrl)
        <p>Имаш право да се откажеш до {{ $withdrawUntil }}. Връщаме неизползваната част от сумата.<br>
            <a href="{{ $withdrawUrl }}">Откажете се от договора тук</a></p>
    @endif
</body>
</html>
