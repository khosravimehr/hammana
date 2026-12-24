@php
    $threshold = (int) setting('referrals.threshold');
    $perFriend = (int) setting('referrals.credits_per_friend');
@endphp
با هر {{ fa_num($threshold) }} دعوت موفق، {{ fa_num((int) setting('referrals.reward_days')) }} روز عضویت@if ($perFriend) و {{ fa_num($threshold * $perFriend) }} اعتبار معرفی ({{ fa_num($perFriend) }} اعتبار برای هر دوست)@endif هدیه می‌گیرید.
@if ($perFriend)
    اعتبارها پس از رسیدن به حد نصاب یکجا اضافه می‌شوند و تا پایان دورهٔ عضویت هدیه معتبرند.
@endif
