@extends ('email')
@section('title', 'We Miss You — Your Family Sanctuary Awaits')

@section('subject', 'We miss you — catch up with your family')

@if (!empty($data['id']))
@section('reference') {{ $data['id'] }} @endsection
@endif

@section('name')
{{ $data['firstName'] }} {{ $data['lastName'] }}
@endsection

@section('content')

@php
    $rawBaseUrl = (string)($_ENV['APP_URL'] ?? getenv('APP_URL') ?: 'https://myfamilyplatform.com');
    $baseUrl = rtrim($rawBaseUrl, '/');
    $famCode = (string)($data['famCode'] ?? '');
    $magicUrl = (string)($data['magicUrl'] ?? "{$baseUrl}/profilePage");
    $daysInactive = (int)($data['daysInactive'] ?? 14);
    $appInstalled = !empty($data['appInstalled']);
@endphp

<p style="margin: 0 0 16px 0; font-size: 16px; color: #292524; line-height: 1.65;">
    Hello <strong>{{ $data['firstName'] }}</strong>,
</p>

<p style="margin: 0 0 22px 0; font-size: 16px; color: #44403c; line-height: 1.65;">
    We miss you! It has been {{ $daysInactive }} days since you last signed in to your private family sanctuary (<strong>{{ $famCode }}</strong>), and your relatives have been keeping the hearth warm.
</p>

<div style="background-color: #fbf7f2; border: 1px solid #efe4d8; border-left: 3px solid #a31621; border-radius: 12px; padding: 20px 22px; margin: 0 0 26px 0;">
    <h4 style="margin: 0 0 8px 0; color: #a31621; font-size: 15px; font-weight: 700;">
        🏡 What Is Waiting For You Back Home
    </h4>
    <ul style="margin: 0; padding-left: 20px; color: #44403c; font-size: 14px; line-height: 1.75;">
        <li>Catch up on recent family photographs, stories, and milestones.</li>
        <li>Explore your interactive family tree and connect with relatives.</li>
        <li>Create a Living Avatar or share a quick update in under a minute.</li>
    </ul>
</div>

<!-- 1-Click Magic CTA Button -->
<table border="0" cellpadding="0" cellspacing="0" width="100%" style="margin: 28px 0 24px 0;">
    <tr>
        <td align="center" class="btn-block">
            <a href="{{ $magicUrl }}" target="_blank" style="background-color: #a31621; color: #ffffff; text-decoration: none; padding: 16px 40px; border-radius: 999px; font-weight: 700; font-size: 16px; display: inline-block;">
                Catch Up With Your Family (1-Click Sign In) &rarr;
            </a>
        </td>
    </tr>
</table>

@if (!$appInstalled)
<div style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 16px 20px; margin: 0 0 20px 0;">
    <p style="margin: 0; font-size: 14px; color: #334155; line-height: 1.6;">
        <strong>📱 Tip:</strong> Haven't downloaded the FamilyPlatform app yet? When you sign in on your phone or computer, tap <strong>Add to Home Screen</strong> (or <strong>Install FamilyPlatform</strong>) for instant family alerts and faster access.
    </p>
</div>
@endif

<p style="margin: 8px 0 0 0; font-size: 13px; color: #a8a29e; text-align: center;">
    This 1-click sign-in link is cryptographically protected and valid for 72 hours.
</p>

@endsection
