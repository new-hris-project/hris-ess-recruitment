{{--
    App\Mail\RecruitmentEmail, in the layout emails.layouts.recruitment (for candidates, Indonesian). api-recruitment-login has
    the same email as one file (no layout); keep the two looking alike.
--}}
@extends('emails.layouts.recruitment')

@section('title', $subjectLine ?: 'Portal Rekrutmen First Resources')

@section('content')
    {{-- Body --}}
    <tr>
        <td style="padding:8px 32px 8px; font-size:15px; line-height:24px; color:#333333;">
            @if ($recipientName)
                <p style="margin:0 0 16px;">Halo {{ $recipientName }},</p>
            @endif
            {{-- **text** in the body is shown bold --}}
            <p style="margin:0;">{!! preg_replace('/\*\*(.+?)\*\*/s', '<strong style="color:#0E4B4B;">$1</strong>', nl2br(e($body))) !!}</p>
        </td>
    </tr>

    {{-- Details --}}
    @if (!empty($details))
        @include('emails.partials.details', ['details' => $details])
    @endif

    {{-- Outro --}}
    @if (!empty($outro))
        <tr>
            <td style="padding:16px 32px 0; font-size:15px; line-height:24px; color:#333333;">
                <p style="margin:0;">{!! preg_replace('/\*\*(.+?)\*\*/s', '<strong style="color:#0E4B4B;">$1</strong>', nl2br(e($outro))) !!}</p>
            </td>
        </tr>
    @endif

    {{-- Action button --}}
    @if ($actionUrl)
        @include('emails.partials.button', ['actionUrl' => $actionUrl, 'actionText' => $actionText ?: 'Buka Portal'])
    @endif

    {{-- Attachment note --}}
    @if (!empty($attachmentFiles))
        <tr>
            <td style="padding:20px 32px 0; font-size:13px; color:#555555;">
                Berkas terlampir pada email ini.
            </td>
        </tr>
    @endif

    {{-- Contact (the recruiter of the PTK) --}}
    @if (!empty($contact['nama']) || !empty($contact['email']))
        <tr>
            <td style="padding:20px 32px 0; font-size:14px; line-height:22px; color:#333333;">
                Jika ada pertanyaan, hubungi
                <strong style="color:#0E4B4B;">{{ $contact['nama'] ?? 'tim rekrutmen kami' }}</strong>@if (!empty($contact['email'])) (<a href="mailto:{{ $contact['email'] }}" style="color:#0E4B4B;">{{ $contact['email'] }}</a>)@endif.
            </td>
        </tr>
    @endif

    {{-- Closing --}}
    <tr>
        <td style="padding:24px 32px 0; font-size:15px; line-height:24px; color:#333333;">
            <p style="margin:0 0 16px;">Terima kasih atas perhatian Anda.</p>
            <p style="margin:0;">Tim Rekrutmen First Resources</p>
        </td>
    </tr>
@endsection

@section('footer')
    @if (!empty($contact['email']))
        Email ini dikirim otomatis; balasan Anda akan diterima oleh {{ $contact['nama'] ?? $contact['email'] }}.
    @else
        Email ini dikirim otomatis, mohon tidak membalas.
    @endif
@endsection
