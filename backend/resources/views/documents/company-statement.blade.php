@php
    /*
     * A company's monthly statement for dompdf (docs/api/COMPANY_ACCOUNTS.md). Bilingual like the invoice: labels in both languages,
     * the reader's language leads. Every Arabic string goes through ArabicShaper (dompdf cannot join Arabic letters).
     */
    $c = $s['company'];
    $leadAr = ($locale ?? 'en') === 'ar';
    $m = fn ($v) => $v->format('en');
    $ar = fn (?string $t) => $t !== null && $t !== '' ? \App\Support\ArabicShaper::shape($t) : '';
    $lab = fn (string $en, string $arText) => e($en).' <span class="arl">'.e($ar($arText)).'</span>';
    $date = fn (?string $d) => $d ? \Carbon\CarbonImmutable::parse($d)->format('d M Y') : '';
    $types = ['order' => ['Order', 'طلب'], 'order_change' => ['Order changed', 'تعديل طلب'], 'cancellation' => ['Order cancelled', 'إلغاء طلب'],
        'refund' => ['Refund', 'استرداد'], 'payment' => ['Payment received', 'دفعة مستلمة'], 'adjustment' => ['Adjustment', 'تسوية']];
    $methods = ['bank_transfer' => ['Bank transfer', 'تحويل بنكي'], 'fawran' => ['Fawran', 'فوران'], 'cheque' => ['Cheque', 'شيك'], 'cash' => ['Cash', 'نقدًا']];
    $month = \Carbon\CarbonImmutable::parse($s['from']);
    $owes = $s['closing']->isPositive();
@endphp
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8">
<style>
    @page { margin: 0; }
    * { font-family: 'DejaVu Sans', sans-serif; }
    body { color: #14161c; font-size: 10.5px; margin: 0; }
    .brand { background: #14161c; color: #faf7f2; padding: 24px 32px 20px; border-bottom: 4px solid #b08d57; }
    .brand td { border: 0; padding: 0; vertical-align: middle; }
    .brand h1 { margin: 0; font-size: 21px; letter-spacing: .6px; }
    .brand .sub { color: #d9c49a; font-size: 10px; letter-spacing: 1.6px; margin-top: 5px; }
    .brand .nameAr { font-size: 19px; text-align: right; }
    .brand .doc { text-align: right; color: #d9c49a; font-size: 10px; margin-top: 6px; letter-spacing: 1px; }
    .wrap { padding: 22px 32px 28px; }
    table { width: 100%; border-collapse: collapse; }
    .arl { color: #7a6a4d; font-size: 9.5px; letter-spacing: 0; text-transform: none; font-weight: normal; }
    .muted { color: #5f6575; }
    .tag { font-size: 8.5px; letter-spacing: 1.2px; text-transform: uppercase; color: #8a7a5f; margin-bottom: 3px; }
    .meta td { border: 0; padding: 0 0 12px; vertical-align: top; width: 50%; }
    .meta .v { font-size: 12px; font-weight: bold; }
    .sum td { border: 1px solid #e2d6c3; padding: 9px 10px; width: 25%; vertical-align: top; }
    .sum .v { font-size: 12.5px; font-weight: bold; margin-top: 3px; }
    .lines { margin-top: 16px; }
    .lines th { text-align: left; font-size: 8.5px; letter-spacing: .8px; text-transform: uppercase; color: #5f6575; border-bottom: 1.5px solid #14161c; padding: 7px 6px; vertical-align: bottom; }
    .lines th .arl { text-transform: none; letter-spacing: 0; display: block; }
    .lines td { padding: 7px 6px; border-bottom: 1px solid #efe7da; vertical-align: top; }
    .r { text-align: right; }
    .small { font-size: 9px; }
    .open td { background: #fbf8f2; font-weight: bold; }
    .close td { border-top: 2px solid #14161c; font-weight: bold; font-size: 11.5px; }
    .stamp { display: inline-block; border: 1.5px solid #b08d57; color: #8a6a2f; padding: 3px 10px; font-size: 10px; font-weight: bold; letter-spacing: 1px; }
    .warn { color: #8f2f2f; }
    .foot { margin-top: 18px; color: #5f6575; font-size: 9px; }
</style></head>
<body>
<div class="brand"><table><tr>
    <td><h1>{{ $brand['name_en'] }}</h1><div class="sub">ACCOUNT STATEMENT &nbsp;·&nbsp; <span style="letter-spacing:0">{{ $ar('كشف حساب') }}</span></div></td>
    <td><div class="nameAr">{{ $ar($brand['name_ar']) }}</div><div class="doc">{{ $month->format('F Y') }}</div></td>
</tr></table></div>

<div class="wrap">
    <table class="meta"><tr>
        <td>
            <div class="tag">{!! $lab('Company', 'الشركة') !!}</div>
            <div class="v">{{ $leadAr && $c->name_ar ? $ar($c->name_ar) : $c->name_en }}</div>
            @if (! $leadAr && $c->name_ar)<div class="muted">{{ $ar($c->name_ar) }}</div>@endif
            <div>{!! $lab('CR no.', 'السجل التجاري') !!} {{ $c->cr_number }}</div>
        </td>
        <td>
            <div class="tag">{!! $lab('Period', 'الفترة') !!}</div>
            <div class="v">{{ $date($s['from']) }} – {{ $date($s['to']) }}</div>
            <div class="tag" style="margin-top:9px">{!! $lab('Payment terms', 'مدة السداد') !!}</div>
            <div>{{ $c->payment_terms_days }} days <span class="arl">{{ $ar($c->payment_terms_days.' يومًا') }}</span> &nbsp;·&nbsp; {!! $lab('Credit limit', 'حد الائتمان') !!} {{ $m($s['credit_limit']) }}</div>
        </td>
    </tr></table>

    <table class="sum"><tr>
        <td><div class="tag">{!! $lab('Opening balance', 'الرصيد الافتتاحي') !!}</div><div class="v">{{ $m($s['opening']) }}</div></td>
        <td><div class="tag">{!! $lab('Charges', 'المبالغ المستحقة') !!}</div><div class="v">{{ $m($s['debits']) }}</div></td>
        <td><div class="tag">{!! $lab('Payments & credits', 'المدفوعات والأرصدة') !!}</div><div class="v">{{ $m($s['credits']) }}</div></td>
        <td><div class="tag">{!! $lab('Closing balance', 'الرصيد الختامي') !!}</div><div class="v">{{ $m($s['closing']) }}</div></td>
    </tr></table>

    <table class="lines">
        <thead><tr>
            <th>Date<span class="arl">{{ $ar('التاريخ') }}</span></th>
            <th>Description<span class="arl">{{ $ar('البيان') }}</span></th>
            <th>Reference<span class="arl">{{ $ar('المرجع') }}</span></th>
            <th class="r">Charge<span class="arl">{{ $ar('مدين') }}</span></th>
            <th class="r">Credit<span class="arl">{{ $ar('دائن') }}</span></th>
            <th class="r">Balance<span class="arl">{{ $ar('الرصيد') }}</span></th>
        </tr></thead>
        <tbody>
            <tr class="open"><td>{{ $date($s['from']) }}</td><td colspan="4">{!! $lab('Opening balance', 'الرصيد الافتتاحي') !!}</td><td class="r">{{ $m($s['opening']) }}</td></tr>
            @forelse ($s['lines'] as $l)
                @php
                    $t = $types[$l['type']] ?? [$l['type'], ''];
                    $method = $l['method'] ? ($methods[$l['method']] ?? [$l['method'], '']) : null;
                @endphp
                <tr>
                    <td>{{ $date($l['date']) }}</td>
                    <td>{{ $leadAr ? $ar($t[1]) : $t[0] }}@if ($method) · {{ $leadAr ? $ar($method[1]) : $method[0] }}@endif
                        @if ($l['due_date'])<div class="small muted">{!! $lab('Due', 'الاستحقاق') !!} {{ $date($l['due_date']) }}</div>@endif
                        @if ($l['note'])<div class="small muted">{{ $leadAr ? $ar($l['note']) : $l['note'] }}</div>@endif</td>
                    <td>{{ $l['reference'] }}</td>
                    <td class="r">{{ $l['direction'] === 'debit' ? $m($l['amount']) : '' }}</td>
                    <td class="r">{{ $l['direction'] === 'credit' ? $m($l['amount']) : '' }}</td>
                    <td class="r">{{ $m($l['balance']) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">{!! $lab('No account activity this month.', 'لا توجد حركات على الحساب خلال هذا الشهر.') !!}</td></tr>
            @endforelse
            <tr class="close"><td>{{ $date($s['to']) }}</td><td colspan="4">{!! $lab('Closing balance', 'الرصيد الختامي') !!}</td><td class="r">{{ $m($s['closing']) }}</td></tr>
        </tbody>
    </table>

    <div style="margin-top:16px">
        @if ($s['overdue']->isPositive())
            <span class="stamp warn">OVERDUE {{ $m($s['overdue']) }} &nbsp;<span class="arl" style="color:inherit">{{ $ar('متأخر السداد') }}</span></span>
        @elseif ($owes)
            <span class="stamp">AMOUNT DUE {{ $m($s['closing']) }} &nbsp;<span class="arl" style="color:inherit">{{ $ar('المبلغ المستحق') }}</span></span>
        @endif
    </div>
    <div class="foot">{{ $brand['name_en'] }} · {{ $c->cr_number }} · {{ $s['month'] }} · QAR · {{ \App\Support\BusinessTime::now()->format('d M Y H:i') }} (Asia/Qatar)</div>
</div>
</body></html>
