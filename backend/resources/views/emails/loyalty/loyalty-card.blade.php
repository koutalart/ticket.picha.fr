@php /** @var string $firstName */ @endphp
@php /** @var string $programName */ @endphp
@php /** @var string $rewardDescription */ @endphp
@php /** @var int $stampsRequired */ @endphp
@php /** @var string $organizerName */ @endphp
@php /** @var string $qrPng */ @endphp
@php /** @var string $cardCode */ @endphp

@php /** @see \HiEvents\Mail\Loyalty\LoyaltyCardMail */ @endphp

<x-mail::message>
# {{ $programName }}

{{ __('Hello :name,', ['name' => $firstName]) }}

{{ __('Here is your loyalty card. Show this QR code at the counter at each order: :count stamps = :reward.', ['count' => $stampsRequired, 'reward' => $rewardDescription]) }}

<div style="text-align: center; margin: 24px 0;">
<img src="{{ $message->embedData($qrPng, 'carte-fidelite.png', 'image/png') }}" alt="QR code" width="240" height="240" style="width: 240px; height: 240px;">
<div style="font-size: 13px; color: #6b7280; margin-top: 8px;">{{ $cardCode }}</div>
</div>

{{ __('The QR code is also attached to this e-mail: save it in your photos to have it at hand.') }}

{{ __('See you soon,') }}<br>
{{ $organizerName }}
</x-mail::message>
