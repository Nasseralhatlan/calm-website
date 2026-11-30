@extends('layouts.admin')

@php
    use App\Enums\OccasionPaymentStatus;
    use App\Enums\OccasionRequestStatus;
    $locale = app()->getLocale();
    $isRtl = $locale === 'ar';
    $fa = $isRtl ? 'font-arabic' : '';

    $types = config('occasions.types');
    $needs = config('occasions.needs');
    $venues = config('occasions.venue_statuses');
    $themes = config('occasions.themes');
    $items = config('occasions.items');
    $payment = $payment ?? null;
    $sar = fn (?int $minor): string => $minor === null ? '—' : number_format($minor / 100, $minor % 100 === 0 ? 0 : 2);

    // Stored keys → readable label. Unknown keys (the app shipped a new option
    // before the web caught up) fall back to the raw key rather than vanishing.
    $label = fn (array $catalogue, ?string $key): string => $key === null
        ? '—'
        : ($catalogue[$key][$isRtl ? 'ar' : 'en'] ?? $key);

    $filters = [
        ['key' => null, 'ar' => 'الكل', 'en' => 'All'],
        ['key' => 'new', 'ar' => 'جديد', 'en' => 'New'],
        ['key' => 'under_processing', 'ar' => 'قيد المعالجة', 'en' => 'Under processing'],
        ['key' => 'ongoing', 'ar' => 'جارٍ التنفيذ', 'en' => 'Ongoing'],
        ['key' => 'completed', 'ar' => 'مكتمل', 'en' => 'Completed'],
    ];

    $paymentFilters = array_merge(
        [['key' => null, 'label' => $isRtl ? 'كل المدفوعات' : 'All payments']],
        // Unpaid requests never reach the queue, so no filter for them.
        array_map(fn (OccasionPaymentStatus $c) => ['key' => $c->value, 'label' => $c->label($isRtl)],
            array_values(array_filter(OccasionPaymentStatus::cases(), fn (OccasionPaymentStatus $c) => $c !== OccasionPaymentStatus::AwaitingDeposit))),
    );
@endphp

@section('title', $isRtl ? 'طلبات المناسبات' : 'Occasion requests')
@section('heading', $isRtl ? 'طلبات المناسبات' : 'Occasion requests')

@section('main')
    {{-- Status filter + search --}}
    <div class="flex items-center justify-between flex-wrap" style="margin-bottom: 16px; gap: 12px;">
        <div class="flex items-center flex-wrap" style="gap: 8px;">
            @foreach($filters as $f)
                <a href="{{ route('admin.occasion-requests.index', array_filter(['status' => $f['key'], 'q' => $search, 'payment' => $payment])) }}"
                   class="text-[13px] font-semibold {{ $fa }}"
                   style="padding: 7px 14px; border-radius: 999px; {{ ($status === $f['key']) ? 'background-color:#222;color:#fff;' : 'background-color:#fff;color:#717171;border:1px solid #ebebeb;' }}">
                    {{ $isRtl ? $f['ar'] : $f['en'] }}
                </a>
            @endforeach
        </div>
        <form method="GET" action="{{ route('admin.occasion-requests.index') }}" class="flex items-center bg-white" style="border-radius: 14px; padding: 4px;">
            @if($status)<input type="hidden" name="status" value="{{ $status }}">@endif
            @if($payment)<input type="hidden" name="payment" value="{{ $payment }}">@endif
            <input type="text" name="q" value="{{ $search }}" placeholder="{{ $isRtl ? 'ابحث بالاسم أو الجوال' : 'Search name or phone' }}"
                   class="bg-transparent text-[14px] text-[#222] focus:outline-none {{ $fa }}" style="padding: 8px 14px;">
            <button type="submit" class="font-semibold text-white bg-[#222]" style="padding: 8px 16px; border-radius: 10px; font-size: 13px;">{{ $isRtl ? 'بحث' : 'Search' }}</button>
        </form>
    </div>

    {{-- Payment stage filter --}}
    <div class="flex items-center flex-wrap" style="gap: 8px; margin-bottom: 16px;">
        @foreach($paymentFilters as $f)
            <a href="{{ route('admin.occasion-requests.index', array_filter(['status' => $status, 'q' => $search, 'payment' => $f['key']])) }}"
               class="text-[12.5px] font-semibold {{ $fa }}"
               style="padding: 6px 12px; border-radius: 999px; {{ ($payment === $f['key']) ? 'background-color:#222;color:#fff;' : 'background-color:#fff;color:#717171;border:1px solid #ebebeb;' }}">
                {{ $f['label'] }}
            </a>
        @endforeach
    </div>

    <p class="text-[14px] text-[#717171]" style="margin-bottom: 12px;">{{ $requests->total() }} {{ $isRtl ? 'طلب' : 'requests' }}</p>

    @if($requests->isEmpty())
        <div class="bg-white text-center text-[#717171]" style="padding: 48px 20px; border-radius: 28px; box-shadow: 0px 10px 30px 0px rgba(0,0,0,0.05);">
            {{ $isRtl ? 'لا توجد طلبات.' : 'No occasion requests.' }}
        </div>
    @else
        <div class="space-y-4">
            @foreach($requests as $req)
                @php
                    $d = $req->details ?? [];
                    $typeLabel = $label($types, $req->occasion_type);
                    // "Other" carries the guest's own words — show those instead.
                    if ($req->occasion_type === 'other' && ! empty($d['occasion_type_other'])) {
                        $typeLabel = $d['occasion_type_other'];
                    }
                    $needKeys = $d['needs'] ?? [];
                @endphp
                <div class="bg-white" style="padding: 18px 20px; border-radius: 20px; box-shadow: 0px 10px 30px 0px rgba(0,0,0,0.05);">
                    <div class="flex items-start justify-between flex-wrap" style="gap: 12px;">
                        <div style="flex: 1; min-width: 260px;">
                            <div class="flex items-center flex-wrap" style="gap: 10px;">
                                <span class="text-[16px] font-bold text-[#222] {{ $fa }}">
                                    {{ $types[$req->occasion_type]['emoji'] ?? '✨' }} {{ $typeLabel }}
                                </span>
                                <span class="text-[14px] font-semibold text-[#222] tabular-nums">
                                    {{ $d['guests'] ?? '—' }} {{ $isRtl ? 'ضيف' : 'guests' }}
                                </span>
                            </div>

                            {{-- Who to call. This is the whole point of the lead. --}}
                            <div class="text-[13px] text-[#222] {{ $fa }}" style="margin-top: 6px;">
                                {{ $req->user?->name ?: ($isRtl ? 'ضيف' : 'Guest') }}
                                @if($req->user?->phone)
                                    · <a href="tel:{{ $req->user->phone }}" class="font-semibold" style="color: #F88379;"><bdi dir="ltr">{{ $req->user->phone }}</bdi></a>
                                @endif
                            </div>
                            <div class="text-[12px] text-[#717171] {{ $fa }}" style="margin-top: 2px;">
                                {{ $req->created_at?->diffForHumans() }}
                            </div>

                            @if($needKeys !== [])
                                <div class="flex items-center flex-wrap" style="gap: 6px; margin-top: 10px;">
                                    @foreach($needKeys as $k)
                                        <span class="text-[12px] text-[#222] {{ $fa }}" style="padding: 4px 10px; border-radius: 999px; background-color: #F7F7F7;">
                                            {{ $needs[$k]['emoji'] ?? '' }} {{ $label($needs, $k) }}
                                        </span>
                                    @endforeach
                                </div>
                            @endif

                            @if(! empty($d['needs_other']))
                                <p class="text-[13px] text-[#222] {{ $fa }}" style="margin-top: 8px;">
                                    <span class="text-[#717171]">{{ $isRtl ? 'شيء آخر:' : 'Something else:' }}</span> {{ $d['needs_other'] }}
                                </p>
                            @endif

                            @if(! empty($d['venue_status']))
                                <p class="text-[13px] {{ $fa }}" style="margin-top: 8px; color: {{ $d['venue_status'] === 'help' ? '#F88379' : '#717171' }};">
                                    {{ $label($venues, $d['venue_status']) }}
                                </p>
                            @endif

                            {{-- Planning flow: date, theme, styling pieces, estimate. --}}
                            @if($req->event_date || $req->color_theme || ! empty($req->items) || $req->estimate_min_sar !== null)
                                <div class="flex items-center flex-wrap text-[13px] text-[#222] {{ $fa }}" style="gap: 8px; margin-top: 10px;">
                                    @if($req->event_date)
                                        <span style="padding: 4px 10px; border-radius: 999px; background-color: #F7F7F7;">
                                            📅 <bdi dir="ltr">{{ $req->event_date->toDateString() }}</bdi>
                                        </span>
                                    @endif
                                    @if($req->color_theme)
                                        <span class="inline-flex items-center" style="gap: 6px; padding: 4px 10px; border-radius: 999px; background-color: #F7F7F7;">
                                            <span style="width: 10px; height: 10px; border-radius: 999px; border: 1px solid #ddd; background-color: {{ $themes[$req->color_theme]['swatch'] ?? '#ccc' }};"></span>
                                            {{ $label($themes, $req->color_theme) }}
                                        </span>
                                    @endif
                                    @foreach($req->items ?? [] as $k)
                                        <span style="padding: 4px 10px; border-radius: 999px; background-color: #F7F7F7;">{{ $label($items, $k) }}</span>
                                    @endforeach
                                    @if($req->estimate_min_sar !== null)
                                        <span class="text-[#717171]">
                                            {{ $isRtl ? 'التقدير:' : 'Estimate:' }}
                                            <bdi dir="ltr" class="tabular-nums">{{ number_format($req->estimate_min_sar) }}–{{ number_format((int) $req->estimate_max_sar) }}</bdi>
                                            {{ $isRtl ? 'ر.س' : 'SAR' }}
                                        </span>
                                    @endif
                                </div>
                            @endif

                            @if(! empty($d['notes']))
                                <p class="text-[14px] text-[#222] {{ $fa }}" style="margin-top: 10px; white-space: pre-line;">{{ $d['notes'] }}</p>
                            @endif
                        </div>

                        <span class="inline-flex items-center text-[11px] font-bold uppercase tracking-wider text-white {{ $fa }}"
                              style="padding: 4px 12px; border-radius: 999px; gap: 6px; background-color: {{ $req->status?->pill() }};">
                            {{ $req->status?->label($isRtl) }}
                        </span>
                    </div>

                    {{-- Deposit (عربون): where the money stands, and the two admin
                         actions. Both are re-checked on the server. --}}
                    @if($req->payment_status)
                        @php $ps = $req->payment_status; @endphp
                        <div class="border-t border-[#ebebeb] {{ $fa }}" style="margin-top: 14px; padding-top: 14px;">
                            <div class="flex items-center flex-wrap text-[13px] text-[#222]" style="gap: 10px;">
                                <span class="inline-flex items-center text-[11px] font-bold text-white"
                                      style="padding: 4px 12px; border-radius: 999px; background-color: {{ $ps->pill() }};">
                                    {{ $ps->label($isRtl) }}
                                </span>
                                <span>
                                    {{ $isRtl ? 'العربون:' : 'Deposit:' }}
                                    <b class="tabular-nums">{{ $sar($req->deposit_amount) }}</b> {{ $isRtl ? 'ر.س' : 'SAR' }}
                                </span>
                                @if($req->deposit_paid_at)
                                    <span class="text-[#717171]">· {{ $isRtl ? 'دُفع' : 'paid' }} <bdi dir="ltr">{{ $req->deposit_paid_at->format('Y-m-d H:i') }}</bdi>@if($req->payment_method) ({{ $req->payment_method }})@endif</span>
                                @endif
                                @if($req->fully_paid_at)
                                    <span class="text-[#717171]">· {{ $isRtl ? 'مدفوع بالكامل' : 'fully paid' }} <bdi dir="ltr">{{ $req->fully_paid_at->format('Y-m-d H:i') }}</bdi></span>
                                @endif
                                @if($req->final_price !== null)
                                    <span>· {{ $isRtl ? 'السعر النهائي:' : 'Final price:' }} <b class="tabular-nums">{{ $sar($req->final_price) }}</b> {{ $isRtl ? 'ر.س' : 'SAR' }}</span>
                                @endif
                                @if($req->refunded_at)
                                    <span class="text-[#717171]">· {{ $isRtl ? 'استُرد' : 'refunded' }} <bdi dir="ltr">{{ $req->refunded_at->format('Y-m-d H:i') }}</bdi></span>
                                @endif
                            </div>

                            @if($ps === OccasionPaymentStatus::DepositPaid)
                                <div class="flex items-center flex-wrap" style="gap: 8px; margin-top: 12px;">
                                    <form method="POST" action="{{ route('admin.occasion-requests.fully-paid', $req) }}"
                                          class="flex items-center flex-wrap" style="gap: 8px;"
                                          onsubmit="return confirm('{{ $isRtl ? 'تأكيد أن العميل دفع المبلغ المتبقي خارج التطبيق؟' : 'Confirm the guest paid the rest outside the app?' }}');">
                                        @csrf
                                        <input type="number" name="final_price" min="0" step="0.01" dir="ltr"
                                               placeholder="{{ $isRtl ? 'السعر النهائي (اختياري)' : 'Final price SAR (optional)' }}"
                                               style="padding: 8px 12px; border: 1px solid #e5e7eb; border-radius: 10px; font-size: 13px; width: 190px;">
                                        <button type="submit" class="calm-press font-bold text-white"
                                                style="padding: 8px 14px; border-radius: 10px; font-size: 13px; background-color: #16a34a;">
                                            {{ $isRtl ? 'تأكيد الدفع الكامل' : 'Mark as fully paid' }}
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.occasion-requests.refund-deposit', $req) }}"
                                          onsubmit="return confirm('{{ $isRtl ? 'استرداد العربون للعميل عبر ميسر؟ لا يمكن التراجع.' : 'Refund the deposit to the guest through Moyasar? This cannot be undone.' }}');">
                                        @csrf
                                        <button type="submit" class="calm-press font-bold"
                                                style="padding: 8px 14px; border-radius: 10px; font-size: 13px; color: #b91c1c; background-color: #fef2f2; border: 1px solid #fecaca;">
                                            {{ $isRtl ? 'استرداد العربون' : 'Refund deposit' }}
                                        </button>
                                    </form>
                                </div>
                            @endif
                        </div>
                    @endif

                    {{-- Move it along the pipeline. Tinted pills rather than bare
                         text — these are the only actions on the row, so they have
                         to read as buttons at a glance. --}}
                    <div class="flex items-center flex-wrap border-t border-[#ebebeb]" style="margin-top: 14px; padding-top: 14px; gap: 8px;">
                        <span class="text-[12px] text-[#717171] {{ $fa }}" style="margin-inline-end: 4px;">
                            {{ $isRtl ? 'نقل إلى' : 'Move to' }}
                        </span>
                        @foreach(OccasionRequestStatus::cases() as $case)
                            @if($req->status !== $case)
                                <form method="POST" action="{{ route('admin.occasion-requests.status', $req) }}">
                                    @csrf
                                    <input type="hidden" name="status" value="{{ $case->value }}">
                                    <button type="submit"
                                            class="calm-press calm-round inline-flex items-center {{ $fa }}"
                                            style="gap: 6px; padding: 8px 15px; border-radius: 999px; font-size: 12.5px; font-weight: 700;
                                                   color: {{ $case->pill() }}; background-color: {{ $case->tint() }};
                                                   border: 1px solid {{ $case->pill() }}33;">
                                        <span style="width: 6px; height: 6px; border-radius: 999px; background-color: {{ $case->pill() }};"></span>
                                        {{ $case->label($isRtl) }}
                                    </button>
                                </form>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>

        @if($requests->hasPages())<div style="margin-top: 24px;">{{ $requests->links() }}</div>@endif
    @endif
@endsection
