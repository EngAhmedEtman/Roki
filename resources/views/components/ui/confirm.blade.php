@props(['message' => 'هل تريد تأكيد العملية؟'])<form {{ $attributes }} data-confirm="{{ $message }}">@csrf {{ $slot }}</form>
