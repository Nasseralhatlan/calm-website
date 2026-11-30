@extends('layouts.app')

{{-- «المناسبات» — web twin of the app's occasions flow (calm-mobile:
     app/(occasions)/home.tsx → app/occasion-plan.tsx → occasion-pay):

       types → theme → venue → guests → date → building → suggestions
             → deposit → Moyasar hosted page → occasions.status

     Public to fill; paying needs an account. Signed-out guests get the login
     modal, which reloads the page — the flow is parked in sessionStorage and
     resumes on the deposit screen. The created request's id is parked too, so
     coming back from Moyasar and paying again re-opens the SAME request
     (POST …/pay) instead of creating a second one.
     Catalogue: config/occasions.php (mirrors calm-mobile constants/occasions.ts). --}}
@php
    $locale = app()->getLocale();
    $isRtl = $locale === 'ar';
    $fa = $isRtl ? 'font-arabic' : '';
    $L = $isRtl ? 'ar' : 'en';
    $img = fn (string $path): string => asset('images/occasions/'.$path.'.webp');

    $homeTypes = collect(config('occasions.home_types'))
        ->map(fn (array $t, string $key): array => [
            'key' => $key, 'label' => $t[$L], 'available' => $t['available'], 'image' => $img('types/'.$key),
        ])->values();

    $themes = collect(config('occasions.themes'))
        ->map(fn (array $t, string $key): array => ['key' => $key, 'label' => $t[$L], 'colors' => $t['colors']])
        ->values();

    $ranges = collect(config('occasions.guest_ranges'))
        ->map(fn (array $r, string $key): array => ['key' => $key] + $r)
        ->values();

    $items = collect(config('occasions.items'))
        ->map(fn (array $i, string $key): array => [
            'key' => $key,
            'label' => $i[$L],
            'desc' => $i['desc_'.$L],
            'price' => $i['price'],
            'perGuests' => $i['per_guests'],
            'image' => $i['image'],
        ])->values();

    $stages = [
        ['key' => 'requirements', 'ar' => 'نجمع متطلباتك', 'en' => 'Collecting your requirements'],
        ['key' => 'options', 'ar' => 'نبحث في كل الخيارات', 'en' => 'Looking up all the options'],
        ['key' => 'compare', 'ar' => 'نقارن مع أفضل مناسبات الناس', 'en' => "Comparing with people's best occasions"],
        ['key' => 'touches', 'ar' => 'نضيف لمساتنا', 'en' => 'Adding our touches'],
    ];
    $stages = array_map(fn (array $s): array => ['label' => $s[$L], 'image' => $img('loading/'.$s['key'])], $stages);

    $copy = [
        'theme' => [
            'title' => $isRtl ? 'ثيم ألوان المناسبة 🎨' : 'Event colour theme 🎨',
            'subtitle' => $isRtl ? 'اختر اللون اللي تبيه لكل تفاصيل مناسبتك: الطاولة، البالونات، الستاند والإضاءة.' : 'Pick the colour for every detail of your event: the table, balloons, photo stand and lighting.',
        ],
        'venue' => [
            'title' => $isRtl ? 'وين بتكون المناسبة؟ 📍' : 'Where will it be? 📍',
            'subtitle' => $isRtl ? 'عندك مكان جاهز، ولا تبينا نساعدك نلقى المكان المناسب؟' : 'Do you already have a place, or would you like us to help you find one?',
        ],
        'guests' => [
            'title' => $isRtl ? 'كم عدد الضيوف المتوقع؟ 👥' : 'How many guests are you expecting? 👥',
            'subtitle' => $isRtl ? 'عدد تقريبي يكفي، نقدر نعدّله بعدين.' : 'A rough number is fine, we can adjust it later.',
        ],
        'date' => [
            'title' => $isRtl ? 'متى موعد المناسبة؟ 📅' : 'When is the occasion? 📅',
            'subtitle' => $isRtl ? 'اختر اليوم، ونرتب كل شي على هالأساس.' : "Pick the day and we'll plan everything around it.",
        ],
    ];

    $sar = $isRtl ? 'ر.س' : 'SAR';
    $chevBack = $isRtl ? 'M9 5l7 7-7 7' : 'M15 5l-7 7 7 7';
    $chevFwd = $isRtl ? 'M15 5l-7 7 7 7' : 'M9 5l7 7-7 7';
@endphp

@section('title', ($isRtl ? 'المناسبات' : 'Occasions').' — Calm')

@section('body')
<style>
    .oc { --coral: #F88379; background: #fff; min-height: 100vh; position: relative; }
    .oc-glow { position: absolute; inset-inline: 0; top: 0; height: 360px; pointer-events: none; transition: background 0.4s; }
    .oc-wrap { position: relative; max-width: 560px; margin: 0 auto; padding: 16px 20px 150px; }
    .oc-top { display: flex; align-items: center; gap: 16px; min-height: 40px; }
    .oc-back { width: 40px; height: 40px; border-radius: 20px; display: flex; align-items: center; justify-content: center; background: rgba(255,255,255,0.7); color: #000; flex-shrink: 0; }
    .oc-progress { flex: 1; display: flex; gap: 8px; }
    .oc-seg { flex: 1; height: 5px; border-radius: 3px; overflow: hidden; background: rgba(0,0,0,0.07); }
    .oc-seg > span { display: block; height: 100%; border-radius: 3px; background: var(--coral); transition: width 0.32s cubic-bezier(.2,.8,.2,1); }
    .oc-title { font-size: 21px; line-height: 29px; font-weight: 700; color: #000; }
    .oc-sub { margin-top: 6px; font-size: 14px; line-height: 21px; color: #6A6A6A; }
    .oc-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
    .oc-full { grid-column: 1 / -1; }
    .oc-card { position: relative; border-radius: 22px; border: 2px solid transparent; background: #fff; box-shadow: 0 10px 20px rgba(122,58,51,0.10); transition: transform 0.18s cubic-bezier(.3,1.6,.5,1), border-color 0.15s; cursor: pointer; text-align: center; }
    .oc-card:active { transform: scale(0.96); }
    .oc-card.is-on { border-color: var(--coral); }
    .oc-check { position: absolute; top: 12px; inset-inline-end: 12px; width: 20px; height: 20px; border-radius: 10px; background: var(--coral); display: flex; align-items: center; justify-content: center; }
    .oc-swatches { display: flex; justify-content: center; }
    .oc-swatch { width: 38px; height: 38px; border-radius: 19px; border: 2.5px solid #fff; box-shadow: 0 2px 4px rgba(0,0,0,0.12); }
    .oc-swatch + .oc-swatch { margin-inline-start: -12px; }
    .oc-venue { display: flex; align-items: center; gap: 16px; padding: 16px; padding-inline-end: 40px; text-align: start; }
    .oc-venue-icon { width: 56px; height: 56px; border-radius: 18px; background: #FFF3F1; display: flex; align-items: center; justify-content: center; font-size: 26px; flex-shrink: 0; }
    .oc-card.is-on .oc-venue-icon { background: #FDE1DD; }
    .oc-cta-bar { position: fixed; inset-inline: 0; bottom: 0; z-index: 30; background: #fff; border-top: 1px solid #EEE; }
    .oc-cta-inner { max-width: 560px; margin: 0 auto; padding: 16px 20px calc(16px + env(safe-area-inset-bottom, 0px)); }
    .oc-cta { width: 100%; min-height: 54px; border-radius: 16px; background: #111; color: #fff; font-size: 16px; font-weight: 700; display: flex; align-items: center; justify-content: center; gap: 8px; transition: transform 0.18s cubic-bezier(.3,1.6,.5,1), background-color 0.2s; }
    .oc-cta:active:not(:disabled) { transform: scale(0.97); }
    .oc-cta:disabled { background: #B6B6B6; cursor: not-allowed; }
    .oc-ghost { width: 100%; min-height: 50px; font-size: 15px; font-weight: 700; color: #000; border-radius: 16px; background: #F4F4F4; }
    .oc-in { animation: ocIn 0.34s cubic-bezier(.2,.8,.2,1) both; }
    @keyframes ocIn { from { opacity: 0; transform: translateY(12px); } to { opacity: 1; transform: none; } }
    .oc-cal-day { height: 42px; border-radius: 21px; font-size: 15px; font-weight: 500; color: #000; display: flex; align-items: center; justify-content: center; }
    .oc-cal-day.is-past { color: #CFCFCF; cursor: default; }
    .oc-cal-day.is-today { box-shadow: inset 0 0 0 1.5px #E5E5E5; }
    .oc-cal-day.is-on { background: var(--coral); color: #fff; font-weight: 700; }
    .oc-row { display: flex; align-items: center; gap: 14px; padding: 12px; padding-inline-end: 62px; text-align: start; }
    .oc-row.is-off { opacity: 0.45; }
    .oc-thumb { width: 74px; height: 74px; border-radius: 18px; background: #FAF6F2; flex-shrink: 0; display: flex; align-items: center; justify-content: center; }
    .oc-thumb img { width: 64px; height: 64px; object-fit: contain; }
    .oc-toggle { position: absolute; inset-inline-end: 14px; top: 50%; margin-top: -17px; width: 34px; height: 34px; border-radius: 17px; display: flex; align-items: center; justify-content: center; transition: transform 0.18s cubic-bezier(.3,1.6,.5,1), background-color 0.15s; }
    .oc-toggle:active { transform: scale(0.85); }
    .oc-toggle.is-on { background: var(--coral); color: #fff; }
    .oc-toggle.is-off { background: #fff; color: #000; box-shadow: inset 0 0 0 1.5px #DDD; }
    .oc-panel { border-radius: 22px; background: #fff; box-shadow: 0 10px 20px rgba(122,58,51,0.10); }
    .oc-sum-row { display: flex; justify-content: space-between; align-items: center; gap: 16px; padding: 14px 18px; font-size: 14px; }
    .oc-sum-row + .oc-sum-row { border-top: 1px solid #F1F1F1; }
    .oc-sheet-bg { position: fixed; inset: 0; z-index: 50; background: rgba(0,0,0,0.35); display: flex; align-items: flex-end; justify-content: center; }
    @media (min-width: 640px) { .oc-sheet-bg { align-items: center; } }
    .oc-sheet { width: 100%; max-width: 480px; background: #fff; border-radius: 28px 28px 0 0; padding: 24px 24px calc(24px + env(safe-area-inset-bottom, 0px)); text-align: center; }
    @media (min-width: 640px) { .oc-sheet { border-radius: 28px; } }
    .oc-stage-img { width: 168px; height: 168px; object-fit: contain; }
    .oc-stage { animation: ocStage 0.32s cubic-bezier(.2,.8,.2,1) both; }
    @keyframes ocStage { from { opacity: 0; transform: translateX(calc(var(--oc-dir) * 70px)) scale(0.8); } to { opacity: 1; transform: none; } }
    .oc-dot { width: 7px; height: 7px; border-radius: 4px; background: rgba(0,0,0,0.1); transition: all 0.3s; }
    .oc-dot.is-on { width: 22px; }
</style>

<div dir="{{ $isRtl ? 'rtl' : 'ltr' }}" class="oc {{ $fa }}" style="--oc-dir: {{ $isRtl ? -1 : 1 }};"
     x-data="calmOccasionFlow(@js([
        'authed' => auth('api')->check(),
        'isRtl' => $isRtl,
        'homeUrl' => route('landing'),
        'storeUrl' => route('occasions.store'),
        'payUrl' => route('occasions.pay', ['occasionRequest' => '__ID__']),
        'tripsUrl' => route('user.trips'),
        'depositSar' => $depositSar,
        'homeTypes' => $homeTypes,
        'themes' => $themes,
        'ranges' => $ranges,
        'items' => $items,
        'stages' => $stages,
        'imgBase' => asset('images/occasions'),
     ]))"
     x-init="init()">

    <div class="oc-glow" :style="'background: linear-gradient(to bottom, ' + glow(0.2) + ', ' + glow(0.06) + ' 55%, ' + glow(0) + ');'"></div>

    {{-- ══ 1. Occasion types (app: (occasions)/home) ══ --}}
    <div x-show="phase === 'types'" class="oc-wrap">
        <div class="oc-top">
            <a href="{{ route('landing') }}" class="oc-back calm-press" aria-label="{{ $isRtl ? 'رجوع' : 'Back' }}">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $chevBack }}"/></svg>
            </a>
        </div>
        <div class="oc-in" style="margin-top: 14px;">
            <h1 class="oc-title" style="font-size: 26px; line-height: 34px;">{{ $isRtl ? 'وش نحتفل فيه؟ ✨' : 'What are we celebrating? ✨' }}</h1>
            <p class="oc-sub">{{ $isRtl ? 'كل مناسبة تستاهل تكون ذكرى حلوة. اختر مناسبتك وخلّ الباقي علينا.' : 'Every occasion deserves to be a sweet memory. Pick yours and leave the rest to us.' }}</p>
        </div>

        <div class="oc-grid" style="margin-top: 22px;">
            <template x-for="(o, i) in cfg.homeTypes.filter(o => o.available)" :key="o.key">
                <button type="button" class="oc-card oc-in" :class="isLastOdd(i, cfg.homeTypes.filter(o => o.available).length) && 'oc-full'" :style="'animation-delay: ' + (60 + i * 50) + 'ms; padding: 14px 10px 16px;'" @click="pickType(o.key)">
                    <img :src="o.image" alt="" style="width: 100%; height: 120px; object-fit: contain;">
                    <span class="block font-bold text-black" style="font-size: 16px; margin-top: 8px;" x-text="o.label"></span>
                </button>
            </template>
        </div>

        <h2 class="font-bold text-black" style="font-size: 17px; margin-top: 30px;">{{ $isRtl ? 'قريباً' : 'Coming soon' }}</h2>
        <div class="oc-grid" style="margin-top: 14px; grid-template-columns: 1fr 1fr 1fr; gap: 12px;">
            <template x-for="o in cfg.homeTypes.filter(o => !o.available)" :key="o.key">
                <div class="oc-panel" style="position: relative; padding: 10px 6px 12px; text-align: center; opacity: 0.75;">
                    <img :src="o.image" alt="" style="width: 100%; height: 70px; object-fit: contain; filter: grayscale(0.35);">
                    <span class="block text-black" style="font-size: 12.5px; font-weight: 500; margin-top: 6px;" x-text="o.label"></span>
                    <span class="font-bold" style="position: absolute; top: 8px; inset-inline-start: 8px; font-size: 11px; color: #fff; background: rgba(0,0,0,0.55); padding: 2px 8px; border-radius: 999px;">{{ $isRtl ? 'قريباً' : 'Soon' }}</span>
                </div>
            </template>
        </div>
    </div>

    {{-- ══ 2. Planning steps + build sequence (app: occasion-plan) ══ --}}
    <div x-show="phase === 'steps' || phase === 'building'" x-cloak class="oc-wrap">
        <div class="oc-top">
            <button type="button" x-show="phase === 'steps'" @click="back()" class="oc-back calm-press" aria-label="{{ $isRtl ? 'رجوع' : 'Back' }}">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $chevBack }}"/></svg>
            </button>
            <span x-show="phase === 'building'" style="width: 40px; height: 40px;"></span>
            <div class="oc-progress">
                <template x-for="(s, i) in STEPS" :key="s">
                    <div class="oc-seg"><span :style="'width: ' + ((phase === 'building' || i <= stepIndex) ? 100 : 0) + '%'"></span></div>
                </template>
            </div>
        </div>

        <template x-if="phase === 'steps'">
            <div>
                <div x-show="occasion" style="text-align: center; margin-top: 6px;">
                    <img :src="occasion?.image" alt="" style="width: 200px; height: 140px; object-fit: contain; display: inline-block;">
                </div>

                {{-- Keyed by step so each step's content re-plays its entrance --}}
                <template x-for="s in [step]" :key="s">
                    <div class="oc-in" style="margin-top: 20px;">
                        <h1 class="oc-title" x-text="COPY[s].title"></h1>
                        <p class="oc-sub" x-text="COPY[s].subtitle"></p>

                        {{-- Theme --}}
                        <div x-show="s === 'theme'" class="oc-grid" style="margin-top: 20px;">
                            <template x-for="(th, i) in cfg.themes" :key="th.key">
                                <button type="button" class="oc-card oc-in" :class="[theme === th.key && 'is-on', isLastOdd(i, cfg.themes.length) && 'oc-full']"
                                        :style="'animation-delay: ' + (100 + i * 45) + 'ms; padding: 20px 12px;'" @click="theme = th.key">
                                    <div class="oc-swatches">
                                        <template x-for="(c, j) in th.colors" :key="j">
                                            <span class="oc-swatch" :style="'background:' + c + '; z-index:' + (th.colors.length - j) + ';'"></span>
                                        </template>
                                    </div>
                                    <span class="block text-black" style="font-size: 15px; margin-top: 12px;" :style="theme === th.key ? 'font-weight: 700;' : 'font-weight: 500;'" x-text="th.label"></span>
                                    <span x-show="theme === th.key" class="oc-check"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5L20 7"/></svg></span>
                                </button>
                            </template>
                        </div>

                        {{-- Venue --}}
                        <div x-show="s === 'venue'" style="margin-top: 20px; display: grid; gap: 16px;">
                            <template x-for="(v, i) in VENUES" :key="v.key">
                                <button type="button" class="oc-card oc-venue oc-in" :class="venue === v.key && 'is-on'"
                                        :style="'animation-delay: ' + (100 + i * 50) + 'ms;'" @click="venue = v.key">
                                    <span class="oc-venue-icon" x-text="v.emoji"></span>
                                    <span style="flex: 1;">
                                        <span class="block font-bold text-black" style="font-size: 16px; line-height: 22px;" x-text="v.title"></span>
                                        <span class="block" style="font-size: 13px; line-height: 19px; color: #6A6A6A; margin-top: 2px;" x-text="v.body"></span>
                                    </span>
                                    <span x-show="venue === v.key" class="oc-check"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5L20 7"/></svg></span>
                                </button>
                            </template>
                        </div>

                        {{-- Guests --}}
                        <div x-show="s === 'guests'" class="oc-grid" style="margin-top: 20px;">
                            <template x-for="(r, i) in cfg.ranges" :key="r.key">
                                <button type="button" class="oc-card oc-in" :class="[guestsRange === r.key && 'is-on', isLastOdd(i, cfg.ranges.length) && 'oc-full']"
                                        :style="'animation-delay: ' + (100 + i * 40) + 'ms; padding: 16px 8px;'" @click="guestsRange = r.key">
                                    <span class="block font-bold tabular-nums" dir="ltr" style="font-size: 20px; line-height: 26px;" :style="guestsRange === r.key ? 'color: var(--coral);' : 'color: #000;'" x-text="r.label"></span>
                                    <span class="block" style="font-size: 13px; color: #8A8A8A; font-weight: 500;">{{ $isRtl ? 'ضيف' : 'guests' }}</span>
                                    <span x-show="guestsRange === r.key" class="oc-check"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5L20 7"/></svg></span>
                                </button>
                            </template>
                        </div>

                        {{-- Date: one month at a time, past days off, 12 months ahead --}}
                        <div x-show="s === 'date'" class="oc-in" style="margin-top: 20px; animation-delay: 100ms;">
                            <div class="oc-panel" style="padding: 16px;">
                                <div class="flex items-center justify-between" style="margin-bottom: 10px;">
                                    <button type="button" @click="monthOffset--" :disabled="monthOffset <= 0" class="oc-back calm-press" :style="monthOffset <= 0 && 'opacity: 0.3;'">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $chevBack }}"/></svg>
                                    </button>
                                    <span class="font-bold text-black" style="font-size: 16px;" x-text="monthLabel()"></span>
                                    <button type="button" @click="monthOffset++" :disabled="monthOffset >= 12" class="oc-back calm-press" :style="monthOffset >= 12 && 'opacity: 0.3;'">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $chevFwd }}"/></svg>
                                    </button>
                                </div>
                                <div class="grid grid-cols-7 text-center" style="font-size: 12.5px; color: #8A8A8A; font-weight: 500; margin-bottom: 6px;">
                                    <template x-for="(w, i) in WEEKDAYS" :key="i"><span x-text="w"></span></template>
                                </div>
                                <div class="grid grid-cols-7" style="row-gap: 4px;">
                                    <template x-for="(d, i) in monthDays()" :key="i">
                                        <button type="button" class="oc-cal-day tabular-nums" :disabled="!d || d.past"
                                                :class="{ 'is-past': d && d.past, 'is-today': d && d.today && date !== d.key, 'is-on': d && date === d.key }"
                                                :style="!d && 'visibility: hidden;'" @click="d && !d.past && (date = d.key)" x-text="d ? d.day : ''"></button>
                                    </template>
                                </div>
                            </div>
                            <p x-show="date" class="text-center" style="margin-top: 16px; font-size: 15px; font-weight: 500; color: var(--coral);" x-text="longDate(date, true)"></p>
                        </div>
                    </div>
                </template>
            </div>
        </template>

        {{-- Build sequence: icon → label shifting through the stages --}}
        <template x-if="phase === 'building'">
            <div style="margin-top: 28px;">
                <div class="oc-in">
                    <h1 class="oc-title">{{ $isRtl ? 'نجهّز تنسيق مناسبتك ✨' : 'Styling your occasion ✨' }}</h1>
                    <p class="oc-sub">{{ $isRtl ? 'لحظات ونوريك اقتراحاتنا لمناسبتك بالألوان اللي اخترتها' : "Just a moment, we'll show you our suggestions in the colours you picked" }}</p>
                </div>
                <div class="flex flex-col items-center" style="margin-top: 48px; min-height: 300px;">
                    <template x-for="st in [cfg.stages[stage]]" :key="stage">
                        <div class="oc-stage flex flex-col items-center">
                            <img :src="st.image" alt="" class="oc-stage-img">
                            <p class="font-bold text-black text-center" style="font-size: 17px; margin-top: 18px;" x-text="st.label"></p>
                        </div>
                    </template>
                    <svg class="calm-spinner" style="margin-top: 22px;" width="22" height="22" viewBox="0 0 24 24" fill="none" :stroke="accentLoader()" stroke-width="3" stroke-linecap="round">
                        <circle cx="12" cy="12" r="10" stroke-opacity="0.25"/><path d="M22 12a10 10 0 0 1-10 10"/>
                    </svg>
                    <div class="flex" style="gap: 6px; margin-top: 22px;">
                        <template x-for="(s, i) in cfg.stages" :key="i">
                            <span class="oc-dot" :class="i === stage && 'is-on'" :style="i <= stage && ('background:' + accentLoader() + ';')"></span>
                        </template>
                    </div>
                </div>
            </div>
        </template>
    </div>

    {{-- ══ 3. Suggestions (app: OccasionPreview) ══ --}}
    <div x-show="phase === 'result'" x-cloak class="oc-wrap">
        <template x-if="phase === 'result'">
            <div class="oc-in">
                <div class="oc-top">
                    <button type="button" @click="phase = 'steps'" class="oc-back calm-press" aria-label="{{ $isRtl ? 'رجوع' : 'Back' }}">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $chevBack }}"/></svg>
                    </button>
                </div>
                <h1 class="oc-title" style="margin-top: 16px;">{{ $isRtl ? 'اقتراحاتنا لمناسبتك 🎉' : 'Our suggestions for your occasion 🎉' }}</h1>
                <p class="oc-sub">{{ $isRtl ? 'هذي القطع اللي نقترحها بألوان ثيمك. اضغط على أي قطعة تشوف تفاصيلها، وشيل اللي ما تبيه.' : "Here are the pieces we suggest in your colours. Tap one for details, and remove anything you don't want." }}</p>

                <div x-show="themeObj()" class="inline-flex items-center oc-panel" style="gap: 10px; padding: 8px 14px 8px 10px; margin-top: 18px; border-radius: 999px;">
                    <div class="oc-swatches">
                        <template x-for="(c, j) in (themeObj()?.colors || [])" :key="j">
                            <span class="oc-swatch" style="width: 24px; height: 24px; border-width: 2px;" :style="'width: 24px; height: 24px; border-width: 2px; background:' + c + '; z-index:' + (4 - j) + ';' + (j ? 'margin-inline-start: -8px;' : '')"></span>
                        </template>
                    </div>
                    <span class="text-black" style="font-size: 14px; font-weight: 500;">{{ $isRtl ? 'ثيم' : 'Theme' }} <span x-text="themeObj()?.label"></span></span>
                </div>

                <div style="display: grid; gap: 14px; margin-top: 18px;">
                    <template x-for="it in cfg.items" :key="it.key">
                        <div class="oc-card" style="text-align: start;" @click="sheet = it.key">
                            <div class="oc-row" :class="!items.includes(it.key) && 'is-off'">
                                <span class="oc-thumb"><img :src="itemImage(it)" alt="" loading="lazy"></span>
                                <span style="flex: 1; min-width: 0;">
                                    <span class="block font-bold text-black truncate" style="font-size: 16px;" x-text="it.label"></span>
                                    <span class="block tabular-nums" style="font-size: 14px; font-weight: 500; color: #4A4A4A; margin-top: 2px;" :style="!items.includes(it.key) && 'text-decoration: line-through;'" x-text="sarRange(price(it))"></span>
                                    <span class="inline-flex items-center" style="gap: 3px; font-size: 13px; color: #8A8A8A; font-weight: 500; margin-top: 4px;">
                                        {{ $isRtl ? 'التفاصيل' : 'Details' }}
                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $chevFwd }}"/></svg>
                                    </span>
                                </span>
                            </div>
                            <button type="button" class="oc-toggle" :class="items.includes(it.key) ? 'is-on' : 'is-off'" @click.stop="toggleItem(it.key)"
                                    :aria-label="items.includes(it.key) ? @js($isRtl ? 'إزالة' : 'Remove') : @js($isRtl ? 'إضافة' : 'Add')">
                                <svg x-show="items.includes(it.key)" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5L20 7"/></svg>
                                <svg x-show="!items.includes(it.key)" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                            </button>
                        </div>
                    </template>
                </div>

                <div class="oc-panel" style="padding: 18px; margin-top: 18px;">
                    <div class="flex items-center justify-between" style="gap: 12px;">
                        <span class="text-black" style="font-size: 15px; font-weight: 500;">{{ $isRtl ? 'التكلفة التقديرية' : 'Estimated cost' }}</span>
                        <span class="font-bold text-black tabular-nums" style="font-size: 17px;" x-text="items.length ? sarRange(estimate()) : '—'"></span>
                    </div>
                    <p style="font-size: 13px; line-height: 19px; color: #6A6A6A; margin-top: 8px;">{{ $isRtl ? 'السعر النهائي يتحدد بعد ما نخطط معك التفاصيل بالضبط.' : 'The final price is set once we plan the exact details with you.' }}</p>
                </div>
            </div>
        </template>
    </div>

    {{-- ══ 4. Deposit (app: OccasionDeposit) ══ --}}
    <div x-show="phase === 'deposit'" x-cloak class="oc-wrap">
        <template x-if="phase === 'deposit'">
            <div class="oc-in">
                <div class="oc-top">
                    <button type="button" @click="!submitting && (phase = 'result')" class="oc-back calm-press" aria-label="{{ $isRtl ? 'رجوع' : 'Back' }}">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $chevBack }}"/></svg>
                    </button>
                </div>
                <h1 class="oc-title" style="margin-top: 16px;">{{ $isRtl ? 'عربون بدء التخطيط ✨' : 'Planning deposit ✨' }}</h1>
                <p class="oc-sub">{{ $isRtl ? 'عشان نبدأ نخطط معك مناسبتك بالضبط مثل ما تبيها، نحتاج عربون بسيط ينخصم من التكلفة النهائية.' : "To start planning your occasion exactly the way you want it, we take a small deposit that's deducted from the final cost." }}</p>

                <div class="oc-panel text-center" style="padding: 22px 18px; margin-top: 20px;">
                    <span class="block" style="font-size: 14px; font-weight: 500; color: #6A6A6A;">{{ $isRtl ? 'مبلغ العربون' : 'Deposit amount' }}</span>
                    <span class="block font-bold text-black tabular-nums" style="font-size: 34px; line-height: 44px; margin-top: 4px;" x-text="sar(cfg.depositSar)"></span>
                    <span class="inline-flex items-center font-bold" style="gap: 5px; margin-top: 10px; font-size: 13px; color: #2E7D4F; background: #E9F6EE; padding: 5px 12px; border-radius: 999px;">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5L20 7"/></svg>
                        {{ $isRtl ? 'مسترد 100%' : '100% refundable' }}
                    </span>
                </div>

                <div style="margin-top: 16px; padding: 16px 18px; border-radius: 18px; background: #E9F6EE;">
                    <span class="block font-bold" style="font-size: 15px; color: #2E7D4F;">{{ $isRtl ? 'عربونك بأمان' : 'Your deposit is safe' }}</span>
                    <span class="block" style="font-size: 13.5px; line-height: 20px; color: #2E5E43; margin-top: 4px;">{{ $isRtl ? 'إذا غيّرت رأيك أو ما عجبك التصميم النهائي قبل ما تعتمده، نرجع لك العربون كامل.' : "If you change your mind or don't love the final design before approving it, we refund the full deposit." }}</span>
                </div>

                <h2 class="font-bold text-black" style="font-size: 17px; margin-top: 26px;">{{ $isRtl ? 'وش يصير بعد الدفع؟' : 'What happens next?' }}</h2>
                <div style="display: grid; gap: 16px; margin-top: 14px;">
                    <template x-for="(st, i) in NEXT_STEPS" :key="i">
                        <div class="flex" style="gap: 14px;">
                            <span class="font-bold flex items-center justify-center" style="width: 30px; height: 30px; border-radius: 15px; color: #fff; font-size: 14px; flex-shrink: 0;" :style="'width: 30px; height: 30px; border-radius: 15px; color: #fff; font-size: 14px; flex-shrink: 0; background:' + accentLoader() + ';'" x-text="i + 1"></span>
                            <span>
                                <span class="block font-bold text-black" style="font-size: 15px;" x-text="st.title"></span>
                                <span class="block" style="font-size: 13.5px; line-height: 20px; color: #6A6A6A; margin-top: 2px;" x-text="st.body"></span>
                            </span>
                        </div>
                    </template>
                </div>

                <h2 class="font-bold text-black" style="font-size: 17px; margin-top: 26px;">{{ $isRtl ? 'ملخص طلبك' : 'Your request' }}</h2>
                <div class="oc-panel" style="margin-top: 14px;">
                    <template x-for="(r, i) in summaryRows()" :key="i">
                        <div class="oc-sum-row">
                            <span style="color: #6A6A6A;" x-text="r.label"></span>
                            <span class="text-black truncate" style="font-weight: 500; max-width: 60%; text-align: end;" x-text="r.value"></span>
                        </div>
                    </template>
                    <div class="oc-sum-row">
                        <span style="color: #6A6A6A;">{{ $isRtl ? 'التكلفة التقديرية' : 'Estimated cost' }}</span>
                        <span class="font-bold text-black tabular-nums" x-text="sarRange(estimate())"></span>
                    </div>
                    <div class="oc-sum-row">
                        <span class="font-bold text-black">{{ $isRtl ? 'المستحق الآن' : 'Due now' }}</span>
                        <span class="font-bold tabular-nums" style="color: var(--coral); font-size: 16px;" x-text="sar(cfg.depositSar)"></span>
                    </div>
                </div>

                <p x-show="error" x-cloak style="font-size: 13.5px; line-height: 19px; color: #C62828; margin-top: 16px; font-weight: 500;" x-text="error"></p>
            </div>
        </template>
    </div>

    {{-- ══ Bottom CTA (per phase) ══ --}}
    <div class="oc-cta-bar" x-show="phase === 'steps' || phase === 'result' || phase === 'deposit'" x-cloak>
        <div class="oc-cta-inner">
            <button type="button" x-show="phase === 'steps'" class="oc-cta" :disabled="!canNext()" @click="next()">{{ $isRtl ? 'التالي' : 'Next' }}</button>

            <button type="button" x-show="phase === 'result'" class="oc-cta" :disabled="items.length === 0" @click="phase = 'deposit'; scrollTop()"
                    x-text="items.length === 0 ? @js($isRtl ? 'اختر قطعة وحدة على الأقل' : 'Pick at least one piece') : @js($isRtl ? 'التالي' : 'Next')"></button>

            <template x-if="phase === 'deposit'">
                <div>
                    <button type="button" class="oc-cta" :disabled="submitting" @click="pay()">
                        <svg x-show="submitting" class="calm-spinner" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><circle cx="12" cy="12" r="10" stroke-opacity="0.25"/><path d="M22 12a10 10 0 0 1-10 10"/></svg>
                        <template x-if="!submitting">
                            <span class="inline-flex items-center" style="gap: 8px;">
                                <svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2a5 5 0 0 0-5 5v3H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2h-1V7a5 5 0 0 0-5-5zm-3 8V7a3 3 0 1 1 6 0v3H9z"/></svg>
                                <span>{{ $isRtl ? 'ادفع العربون' : 'Pay deposit' }} · <span class="tabular-nums" x-text="sar(cfg.depositSar)"></span></span>
                            </span>
                        </template>
                    </button>
                    <p class="text-center" style="font-size: 12.5px; color: #8A8A8A; margin-top: 8px;">{{ $isRtl ? 'دفع آمن · مسترد 100%' : 'Secure payment · 100% refundable' }}</p>
                </div>
            </template>
        </div>
    </div>

    {{-- ══ Piece details sheet (app: occasion-item) ══ --}}
    <div x-show="sheet" x-cloak class="oc-sheet-bg" @click.self="sheet = null" @keydown.escape.window="sheet = null" x-transition.opacity>
        <template x-if="sheet">
            <div class="oc-sheet oc-in" x-data="{ it: cfg.items.find(i => i.key === sheet) }">
                <img :src="itemImage(it)" alt="" style="width: 220px; height: 220px; object-fit: contain; display: inline-block;">
                <h3 class="font-bold text-black" style="font-size: 20px; margin-top: 8px;" x-text="it.label"></h3>
                <p class="tabular-nums" style="font-size: 15px; color: #4A4A4A; margin-top: 4px; font-weight: 500;" x-text="sarRange(price(it))"></p>
                <p style="font-size: 14.5px; line-height: 23px; color: #6A6A6A; margin-top: 12px;" x-text="it.desc"></p>
                <button type="button" class="oc-ghost calm-press" style="margin-top: 20px;" @click="sheet = null">{{ $isRtl ? 'تم' : 'Done' }}</button>
            </div>
        </template>
    </div>
</div>

<script>
    function calmOccasionFlow(cfg) {
        const AR = cfg.isRtl;
        // Parked flow: survives the login modal's reload and the round trip to
        // Moyasar (browser back). `created` makes "pay again" reuse the request.
        const STASH = 'calm:occasion:flow';
        const CREATED = 'calm:occasion:created';
        const STAGE_MS = 1100;
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

        const todayKey = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Riyadh' }).format(new Date());
        const [ty, tm] = todayKey.split('-').map(Number);
        const num = new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 });
        const longFmt = (withWeekday) => new Intl.DateTimeFormat(AR ? 'ar-SA-u-ca-gregory-nu-latn' : 'en-US',
            Object.assign({ day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' }, withWeekday ? { weekday: 'long' } : {}));

        return {
            cfg,
            STEPS: ['theme', 'venue', 'guests', 'date'],
            COPY: @js($copy),
            WEEKDAYS: AR ? ['ح', 'ن', 'ث', 'ر', 'خ', 'ج', 'س'] : ['S', 'M', 'T', 'W', 'T', 'F', 'S'],
            VENUES: [
                { key: 'have', emoji: '🏡', title: AR ? 'عندي مكان' : 'I have a place', body: AR ? 'المكان جاهز، وتبينا نجهّز المناسبة فيه.' : "The place is ready, we'll set up the occasion there." },
                { key: 'help', emoji: '🔍', title: AR ? 'ساعدوني ألقى مكان' : 'Help me find a place', body: AR ? 'نقترح عليك أماكن تناسب مناسبتك وعدد ضيوفك.' : "We'll suggest places that suit your occasion and guest count." },
            ],
            NEXT_STEPS: [
                { title: AR ? 'نتواصل معك خلال 24 ساعة' : 'We reach out within 24 hours', body: AR ? 'نتعرّف على تفاصيل مناسبتك وذوقك بالضبط.' : 'We get to know your occasion and taste in detail.' },
                { title: AR ? 'نصمم لك تصوّر كامل' : 'We design the full look', body: AR ? 'تصاميم بألوانك تقدر تعدّل عليها لين ترضيك.' : "Designs in your colours that you can tweak until they're right." },
                { title: AR ? 'تعتمد وتدفع الباقي' : 'You approve, then pay the rest', body: AR ? 'والعربون ينخصم من المبلغ النهائي.' : 'The deposit is deducted from the final amount.' },
            ],

            phase: 'types',
            type: null,
            stepIndex: 0,
            theme: null,
            venue: null,
            guestsRange: null,
            date: null,
            monthOffset: 0,
            stage: 0,
            items: cfg.items.map(i => i.key),
            sheet: null,
            submitting: false,
            error: '',
            // { id, sig } of the request already sent; reused only while the
            // answers still match (changed answers = a new request).
            created: null,

            get step() { return this.STEPS[this.stepIndex]; },
            get occasion() { return cfg.homeTypes.find(o => o.key === this.type) || null; },

            init() {
                window.calmTrackOnce?.('occasion', 'start');
                try { this.created = JSON.parse(sessionStorage.getItem(CREATED) || 'null'); } catch (e) { this.created = null; }

                const stashed = sessionStorage.getItem(STASH);
                if (stashed) {
                    try {
                        const s = JSON.parse(stashed);
                        Object.assign(this, s, { submitting: false, error: '', sheet: null });
                        // Back from the login modal with a pay pending → finish it.
                        if (s.payPending && cfg.authed) {
                            sessionStorage.setItem(STASH, this.snapshot());
                            this.$nextTick(() => this.pay());
                        }
                    } catch (e) { sessionStorage.removeItem(STASH); }
                } else {
                    // Deep link: /occasions?type=birthday opens that occasion.
                    const t = new URLSearchParams(location.search).get('type');
                    if (t && cfg.homeTypes.some(o => o.key === t && o.available)) this.pickType(t);
                }

                // Browser back from Moyasar can restore this page from the
                // bfcache mid-submit — never leave the button spinning.
                window.addEventListener('pageshow', () => { this.submitting = false; });
            },

            // ── helpers ──
            themeObj() { return cfg.themes.find(t => t.key === this.theme) || null; },
            accent() {
                const t = this.themeObj();
                if (!t) return '#F88379';
                return t.key === 'white' ? t.colors[3] : t.colors[0];
            },
            accentLoader() { return this.theme === 'white' ? '#B5A48A' : this.accent(); },
            isLastOdd(i, len) { return len % 2 === 1 && i === len - 1; },
            // Top glow: coral until a theme is picked, then the theme colour.
            glow(alpha) {
                const hex = this.accent();
                const n = parseInt(hex.slice(1), 16);
                return `rgba(${(n >> 16) & 255}, ${(n >> 8) & 255}, ${n & 255}, ${alpha})`;
            },
            sar(v) { return AR ? `${num.format(v)} ر.س` : `${num.format(v)} SAR`; },
            sarRange(p) { return `${num.format(p.min)} – ${this.sar(p.max)}`; },
            price(it) {
                const r = cfg.ranges.find(r => r.key === this.guestsRange);
                const f = it.perGuests ? (r?.factor ?? 1) : 1;
                const round = (n) => Math.round((n * f) / 50) * 50;
                return { min: round(it.price[0]), max: round(it.price[1]) };
            },
            estimate() {
                return cfg.items.filter(i => this.items.includes(i.key)).reduce((acc, i) => {
                    const p = this.price(i);
                    return { min: acc.min + p.min, max: acc.max + p.max };
                }, { min: 0, max: 0 });
            },
            itemImage(it) {
                return `${cfg.imgBase}/build/${this.theme ? this.theme + '/' : ''}${it.image}.webp`;
            },
            longDate(key, withWeekday) {
                if (!key) return '';
                const [y, m, d] = key.split('-').map(Number);
                return longFmt(withWeekday).format(new Date(Date.UTC(y, m - 1, d)));
            },
            scrollTop() { window.scrollTo({ top: 0 }); },

            // ── calendar ──
            monthDate() { return new Date(Date.UTC(ty, tm - 1 + this.monthOffset, 1)); },
            monthLabel() {
                return new Intl.DateTimeFormat(AR ? 'ar-SA-u-ca-gregory-nu-latn' : 'en-US', { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(this.monthDate());
            },
            monthDays() {
                const first = this.monthDate();
                const y = first.getUTCFullYear(), m = first.getUTCMonth();
                const count = new Date(Date.UTC(y, m + 1, 0)).getUTCDate();
                const cells = Array(first.getUTCDay()).fill(null);
                for (let d = 1; d <= count; d++) {
                    const key = `${y}-${String(m + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
                    cells.push({ day: d, key, past: key < todayKey, today: key === todayKey });
                }
                return cells;
            },

            // ── flow ──
            pickType(key) {
                this.type = key;
                this.phase = 'steps';
                this.stepIndex = 0;
                window.calmTrack?.('occasion', 'type', { type: key });
                this.scrollTop();
            },
            canNext() {
                return { theme: !!this.theme, venue: !!this.venue, guests: !!this.guestsRange, date: !!this.date }[this.step];
            },
            back() {
                if (this.stepIndex > 0) { this.stepIndex--; return; }
                this.phase = 'types';
                this.type = null;
            },
            next() {
                if (!this.canNext()) return;
                if (this.stepIndex < this.STEPS.length - 1) {
                    this.stepIndex++;
                    this.scrollTop();
                    return;
                }
                this.build();
            },
            build() {
                this.phase = 'building';
                this.stage = 0;
                this.scrollTop();
                const tick = () => {
                    if (this.stage < cfg.stages.length - 1) {
                        this.stage++;
                        setTimeout(tick, STAGE_MS);
                    } else {
                        this.phase = 'result';
                        this.scrollTop();
                    }
                };
                setTimeout(tick, STAGE_MS + 320);
            },
            toggleItem(key) {
                const i = this.items.indexOf(key);
                if (i === -1) this.items.push(key); else this.items.splice(i, 1);
                // Keep config order so the payload matches the app's.
                this.items = cfg.items.map(x => x.key).filter(k => this.items.includes(k));
            },
            summaryRows() {
                const range = cfg.ranges.find(r => r.key === this.guestsRange);
                return [
                    { label: AR ? 'المناسبة' : 'Occasion', value: this.occasion?.label ?? '—' },
                    { label: AR ? 'التاريخ' : 'Date', value: this.date ? this.longDate(this.date, false) : '—' },
                    { label: AR ? 'عدد الضيوف' : 'Guests', value: range?.label ?? '—' },
                    { label: AR ? 'ثيم الألوان' : 'Colour theme', value: this.themeObj()?.label ?? '—' },
                    { label: AR ? 'مقترحات المناسبة' : 'Occasion suggestions', value: cfg.items.filter(i => this.items.includes(i.key)).map(i => i.label).join('، ') },
                ];
            },
            snapshot(extra = {}) {
                return JSON.stringify(Object.assign({
                    phase: this.phase, type: this.type, stepIndex: this.stepIndex, theme: this.theme,
                    venue: this.venue, guestsRange: this.guestsRange, date: this.date,
                    items: [...this.items], monthOffset: this.monthOffset,
                }, extra));
            },
            payload() {
                const range = cfg.ranges.find(r => r.key === this.guestsRange);
                const est = this.estimate();
                return {
                    occasion_type: this.type,
                    needs: [],
                    guests: range?.min ?? 1,
                    venue_status: this.venue,
                    color_theme: this.theme,
                    event_date: this.date,
                    items: [...this.items],
                    estimate_min: est.min,
                    estimate_max: est.max,
                };
            },
            retryMessage() {
                return AR ? 'تعذّر فتح صفحة الدفع حالياً، حاول مرة ثانية.' : "Couldn't open the payment page right now, please try again.";
            },

            async pay() {
                if (this.submitting) return;
                this.error = '';

                // Signed out: park the flow, sign in, resume here on reload.
                if (!cfg.authed) {
                    sessionStorage.setItem(STASH, this.snapshot({ payPending: true }));
                    window.dispatchEvent(new CustomEvent('calm-open-login', { detail: { reason: 'occasion' } }));
                    return;
                }

                this.submitting = true;
                // The request is created once; later taps (back from Moyasar) only
                // ask for a fresh page — unless the answers changed since.
                const sig = JSON.stringify(this.payload());
                const reuse = this.created && this.created.sig === sig ? this.created.id : null;
                const url = reuse ? cfg.payUrl.replace('__ID__', reuse) : cfg.storeUrl;
                try {
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                        credentials: 'same-origin',
                        body: reuse ? '{}' : sig,
                    });
                    const body = await res.json().catch(() => ({}));

                    if (res.status === 401) {
                        sessionStorage.setItem(STASH, this.snapshot({ payPending: true }));
                        window.dispatchEvent(new CustomEvent('calm-open-login', { detail: { reason: 'occasion' } }));
                        this.submitting = false;
                        return;
                    }
                    if (!res.ok) {
                        // A stale id (deleted / someone else's) → start a fresh request next tap.
                        if (reuse && (res.status === 403 || res.status === 404)) {
                            this.created = null;
                            sessionStorage.removeItem(CREATED);
                        }
                        const errs = body?.data?.errors || body?.errors;
                        const first = errs ? Object.values(errs)[0]?.[0] : null;
                        this.error = (res.status === 422 && first) ? first : this.retryMessage();
                        this.submitting = false;
                        return;
                    }

                    if (!reuse) {
                        window.calmTrack?.('occasion', 'submit', {
                            occasion_type: this.type, color_theme: this.theme, guests_range: this.guestsRange,
                            venue_status: this.venue, event_date: this.date, items: this.items.join(','),
                        });
                    }
                    if (body.request?.id) {
                        this.created = { id: body.request.id, sig };
                        sessionStorage.setItem(CREATED, JSON.stringify(this.created));
                    }

                    const status = body.request?.payment_status;
                    if (status === 'deposit_paid' || status === 'fully_paid') {
                        this.clearStash();
                        window.location.href = body.status_url;
                        return;
                    }
                    if (body.payment_url) {
                        // Keep the flow so browser-back from Moyasar lands on this
                        // deposit screen with everything still filled in.
                        sessionStorage.setItem(STASH, this.snapshot({ phase: 'deposit' }));
                        window.location.href = body.payment_url;
                        return;
                    }
                    this.error = this.retryMessage();
                } catch (e) {
                    this.error = AR ? 'تحقّق من اتصالك بالإنترنت وحاول مرة أخرى.' : 'Check your connection and try again.';
                }
                this.submitting = false;
            },
            clearStash() {
                sessionStorage.removeItem(STASH);
                sessionStorage.removeItem(CREATED);
            },
        };
    }
</script>
@endsection
