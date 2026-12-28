@extends('partner.layout', ['token' => '', 'today' => ''])
@section('body')
<main class="grid min-h-screen place-items-center px-4 py-10">
    <section class="card w-full max-w-sm space-y-3 p-7 text-center" role="alert">
        <img src="{{ app(\App\Domain\Branding\Services\SiteIconService::class)->markUrl() }}" alt="" class="mx-auto block size-11 shrink-0 rounded-full">
        <h1 class="font-display text-2xl font-semibold leading-tight">This link is no longer active</h1>
        <p class="text-sm text-ink-500">Please ask {{ config('platform.brand.name_en') }} for a new link.</p>
        <hr class="border-sand-200 dark:border-ink-700">
        <h2 class="font-display text-xl font-semibold" dir="rtl" lang="ar">هذا الرابط لم يعد فعّالاً</h2>
        <p class="text-sm text-ink-500" dir="rtl" lang="ar">يرجى طلب رابط جديد من {{ config('platform.brand.name_ar') ?? config('platform.brand.name_en') }}.</p>
    </section>
</main>
@endsection
