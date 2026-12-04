@props(['message' => 'هل تريد تأكيد العملية؟'])
<form method="post" {{ $attributes }} data-confirm="{{ $message }}">@csrf {{ $slot }}</form>
