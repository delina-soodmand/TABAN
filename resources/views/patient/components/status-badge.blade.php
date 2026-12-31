@props([
  'status',
  'type' => 'appointment', // appointment | payment | refund | maintenance | notification | integration
])

@php
  $value = $status instanceof \BackedEnum ? $status->value : (string) $status;

  // Labels & styles mirror resources/views/admin/components/status-badge.blade.php
  // and are mapped 1:1 to the real cases in app/Enums/*.
  $maps = [
    'appointment' => [
      'pending'       => ['در انتظار ثبت', 'status-warn'],
      'awaiting_call' => ['در انتظار تماس پذیرش', 'status-accent'],
      'confirmed'     => ['تأیید شده', 'status-ok'],
      'checked_in'    => ['پذیرش شده', 'status-info'],
      'in_progress'   => ['در حال تصویربرداری', 'status-info'],
      'completed'     => ['تکمیل شده', 'status-ok'],
      'cancelled'     => ['لغو شده', 'status-danger'],
      'no_show'       => ['عدم مراجعه', 'status-neutral'],
    ],
    'payment' => [
      'pending'            => ['در انتظار پرداخت', 'status-warn'],
      'paid'               => ['پرداخت شده', 'status-ok'],
      'failed'             => ['ناموفق', 'status-danger'],
      'cancelled'          => ['لغو شده', 'status-neutral'],
      'refunded'           => ['مسترد شده', 'status-accent'],
      'partially_refunded' => ['استرداد جزئی', 'status-info'],
    ],
    'refund' => [
      'pending'   => ['در انتظار استرداد', 'status-warn'],
      'processed' => ['انجام شده', 'status-ok'],
      'failed'    => ['ناموفق', 'status-danger'],
    ],
    'maintenance' => [
      'planned'     => ['برنامه‌ریزی شده', 'status-info'],
      'in_progress' => ['در دست تعمیر', 'status-warn'],
      'completed'   => ['اتمام سرویس', 'status-ok'],
      'cancelled'   => ['لغو شده', 'status-neutral'],
    ],
    'notification' => [
      'queued'    => ['در صف ارسال', 'status-neutral'],
      'sent'      => ['ارسال شده', 'status-info'],
      'delivered' => ['تحویل شده', 'status-ok'],
      'failed'    => ['ناموفق', 'status-danger'],
    ],
    'integration' => [
      'pending' => ['در انتظار', 'status-warn'],
      'success' => ['موفق', 'status-ok'],
      'failed'  => ['خطا', 'status-danger'],
    ],
  ];

  [$label, $class] = $maps[$type][$value] ?? [$value, 'status-neutral'];
@endphp

<span {{ $attributes->merge(['class' => 'status-pill ' . $class]) }}>{{ $label }}</span>
