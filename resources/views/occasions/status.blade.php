@extends('layouts.app')

{{-- Where Moyasar returns the payer after the occasion deposit — web twin of
     the app's occasion-paid screen. The controller already re-checked with
     Moyasar, so this renders the true state:
       paid          → "Deposit received 🎉"
       not completed → left the page / declined: request saved, pay again
       awaiting      → payment just made: poll payment-status ~20s, then
                       paid or "waiting for the bank" (the webhook still
                       settles it later). --}}
@php
    $locale = app()->getLocale();
    $isRtl = $locale === 'ar';
    $fa = $isRtl ? 'font-arabic' : '';
    $status = $occasionRequest->payment_status?->value;
    $paid = in_array($status, ['deposit_paid', 'fully_paid'], true);
    $awaiting = $status === 'awaiting_deposit';
    $initial = $paid ? 'paid' : ($awaiting ? ($notCompleted ? 'unpaid' : 'checking') : 'other');
    $typeImage = array_key_exists($occasionRequest->occasion_type, config('occasions.home_types'))
        ? asset('images/occasions/types/'.$occasionRequest->occasion_type.'.webp')
        : null;
@endphp

@section('title', ($isRtl ? 'دفع العربون' : 'Deposit payment').' — Calm')

@section('body')
<div dir="{{ $isRtl ? 'rtl' : 'ltr' }}" class="min-h-screen flex flex-col {{ $fa }}" style="background: #fff;"
     x-data="calmOccasionStatus(@js([
        'state' => $initial,
        'statusUrl' => '/api/occasion-requests/'.$occasionRequest->id.'/payment-status',
        'payUrl' => route('occasions.pay', $occasionRequest),
        'successLottie' => '/assets/lottie/booking-success.json',
        'pendingLottie' => '/assets/lottie/booking-pending.json',
        'isRtl' => $isRtl,
     ]))" x-init="init()">

    <div class="flex-1 flex flex-col items-center justify-center text-center" style="padding: 40px 24px; gap: 16px;">
        <div style="width: 150px; height: 150px; display: flex; align-items: center; justify-content: center;">
            <div x-ref="anim" x-show="state !== 'unpaid' && state !== 'other'" style="width: 150px; height: 150px;"></div>
            @if($typeImage)
                <img x-show="state === 'unpaid' || state === 'other'" x-cloak src="{{ $typeImage }}" alt="" style="width: 150px; height: 110px; object-fit: contain;">
            @endif
        </div>

        <div style="max-width: 360px;">
            <h1 class="font-bold text-black" style="font-size: 22px; line-height: 30px;" x-text="title()"></h1>
            <p style="font-size: 14px; line-height: 22px; color: #6B7280; margin-top: 8px;" x-text="subtitle()"></p>
            <p x-show="error" x-cloak style="font-size: 13.5px; color: #C62828; margin-top: 12px; font-weight: 500;" x-text="error"></p>
        </div>
    </div>

    <div x-show="state !== 'checking'" x-cloak style="padding: 0 20px calc(18px + env(safe-area-inset-bottom, 0px));">
        <div class="mx-auto w-full" style="max-width: 560px; display: grid; gap: 8px;">
            <button type="button" x-show="state === 'unpaid' || state === 'pending'" @click="pay()" :disabled="paying"
                    class="calm-press w-full flex items-center justify-center font-bold text-white"
                    style="min-height: 54px; border-radius: 16px; font-size: 16px; background: #111; gap: 8px;">
                <svg x-show="paying" class="calm-spinner" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><circle cx="12" cy="12" r="10" stroke-opacity="0.25"/><path d="M22 12a10 10 0 0 1-10 10"/></svg>
                <span x-show="!paying">{{ $isRtl ? 'ادفع العربون' : 'Pay deposit' }}</span>
            </button>
            <a href="{{ route('user.trips') }}"
               class="calm-press w-full flex items-center justify-center font-bold"
               :style="(state === 'unpaid' || state === 'pending') ? 'min-height: 54px; border-radius: 16px; font-size: 16px; background: #F4F4F4; color: #111;' : 'min-height: 54px; border-radius: 16px; font-size: 16px; background: #111; color: #fff;'">
                {{ $isRtl ? 'عرض طلباتي' : 'View my orders' }}
            </a>
            <a href="{{ route('landing') }}" class="calm-press w-full flex items-center justify-center font-bold text-black" style="min-height: 50px; font-size: 15px;">
                {{ $isRtl ? 'الرئيسية' : 'Home' }}
            </a>
        </div>
    </div>
</div>

<script>
    function calmOccasionStatus(init) {
        const AR = init.isRtl;
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const COPY = {
            checking: [AR ? 'نتحقق من دفعتك' : 'Confirming your payment',
                       AR ? 'لحظات ونتأكد من حالة الدفع… لا تغلق هذه الصفحة.' : "Just a moment while we check the payment… please don't close this page."],
            paid: [AR ? 'وصلنا العربون! 🎉' : 'Deposit received! 🎉',
                   AR ? 'بدأنا نخطط لمناسبتك، وبنتواصل معك خلال 24 ساعة. تقدر تتابع كل مرحلة من طلباتي.' : "We've started planning your occasion and will reach out within 24 hours. Follow every step in My orders."],
            pending: [AR ? 'ننتظر تأكيد البنك' : 'Waiting for the bank',
                      AR ? 'إذا تم الدفع فعلاً بنأكده تلقائياً أول ما يوصلنا تأكيد البنك. تقدر تتابعه من طلباتي.' : "If the payment went through, we'll confirm it automatically once the bank notifies us. Follow it in My orders."],
            unpaid: [AR ? 'ما اكتمل الدفع' : "Payment wasn't completed",
                     AR ? 'طلبك محفوظ. تقدر تدفع العربون الحين، أو لاحقاً من طلباتي.' : 'Your request is saved. Pay the deposit now, or later from My orders.'],
            other: [AR ? 'طلبك محفوظ' : 'Your request is saved',
                    AR ? 'تقدر تتابع حالة طلبك من طلباتي.' : 'You can follow your request in My orders.'],
        };

        return {
            state: init.state,
            paying: false,
            error: '',
            anim: null,

            init() {
                // The flow page parks its answers for the Moyasar round trip;
                // once we know the outcome they're no longer needed.
                if (this.state === 'paid') {
                    sessionStorage.removeItem('calm:occasion:flow');
                    sessionStorage.removeItem('calm:occasion:created');
                }
                if (this.state === 'checking' || this.state === 'paid') this.mountAnim();
                if (this.state === 'checking') this.poll();
            },
            title() { return COPY[this.state][0]; },
            subtitle() { return COPY[this.state][1]; },

            // Every 2s for up to ~20s, like the app. "pending" isn't a failure:
            // the webhook still marks a late payment paid.
            async poll() {
                for (let i = 0; i < 10; i++) {
                    await new Promise(r => setTimeout(r, 2000));
                    try {
                        const res = await fetch(init.statusUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                        const s = (await res.json())?.data?.payment_status;
                        if (s === 'deposit_paid' || s === 'fully_paid') return this.toPaid();
                        if (s && s !== 'awaiting_deposit') { this.state = 'other'; return; }
                    } catch (e) { /* transient — keep polling */ }
                }
                this.state = 'pending';
                this.anim?.destroy(); this.anim = null;
                this.mountAnim();
            },
            toPaid() {
                this.state = 'paid';
                sessionStorage.removeItem('calm:occasion:flow');
                sessionStorage.removeItem('calm:occasion:created');
                if (this.anim) { this.anim.loop = false; this.anim.playSegments([85, 145], true); }
                else this.mountAnim();
            },

            async pay() {
                if (this.paying) return;
                this.paying = true;
                this.error = '';
                try {
                    const res = await fetch(init.payUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                        credentials: 'same-origin',
                        body: '{}',
                    });
                    const body = await res.json().catch(() => ({}));
                    const s = body.request?.payment_status;
                    if (res.ok && (s === 'deposit_paid' || s === 'fully_paid')) { this.paying = false; return this.toPaid(); }
                    if (res.ok && body.payment_url) { window.location.href = body.payment_url; return; }
                    if (res.status === 422) { window.location.reload(); return; } // paid meanwhile
                    this.error = AR ? 'تعذّر فتح صفحة الدفع حالياً، حاول مرة ثانية.' : "Couldn't open the payment page right now, please try again.";
                } catch (e) {
                    this.error = AR ? 'تحقّق من اتصالك بالإنترنت وحاول مرة أخرى.' : 'Check your connection and try again.';
                }
                this.paying = false;
            },

            async mountAnim() {
                try {
                    const pending = this.state === 'pending';
                    const [lottie, res] = await Promise.all([
                        window.loadLottie(),
                        fetch(pending ? init.pendingLottie : init.successLottie),
                    ]);
                    const animationData = await res.json();
                    this.anim = lottie.loadAnimation({
                        container: this.$refs.anim, renderer: 'svg',
                        loop: this.state === 'checking', autoplay: false, animationData,
                    });
                    if (pending) this.anim.play();
                    else if (this.state === 'paid') this.anim.playSegments([85, 145], true);
                    else this.anim.playSegments([0, 85], true);
                } catch (e) { /* the page works without the animation */ }
            },
        };
    }
</script>
@endsection
