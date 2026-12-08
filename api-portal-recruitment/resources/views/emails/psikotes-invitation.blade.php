{{-- App\Mail\PsikotesInvitationEmail: the psikotes login and instructions (text of api-talent-acquisition's emails.psikotest). --}}
@extends('emails.layouts.recruitment')

@section('title', 'Undangan Psikotes')

@section('content')
    {{-- Body --}}
    <tr>
        <td style="padding:8px 32px 8px; font-size:15px; line-height:24px; color:#333333;">
            <p style="margin:0 0 16px;">Yth. Bapak/Ibu <strong style="color:#0E4B4B;">{{ $email }}</strong></p>
            <p style="margin:0 0 16px;">Dengan hormat,</p>
            <p style="margin:0 0 16px;">Kami informasikan bahwa Anda telah menerima notifikasi pendaftaran psikotes pada tanggal: {{ $sentAt }}</p>
            @if ($tanggalAkhir)
                <p style="margin:0 0 16px;">Psikotest akan dilaksanakan pada tanggal: {{ $tanggalAwal }} - {{ $tanggalAkhir }}</p>
            @endif
            <p style="margin:0;">Sebagai bagian dari proses rekrutmen, berikut tautan untuk pelaksanaan psikotes:</p>
        </td>
    </tr>

    {{-- Login --}}
    @include('emails.partials.details', ['details' => ['🔗 Link' => $url ?? '-', '📧 Email' => $email, '🔐 Password' => $password]])

    @if ($url)
        @include('emails.partials.button', ['actionUrl' => $url, 'actionText' => 'Mulai Psikotes'])
    @endif

    {{-- Instructions --}}
    <tr>
        <td style="padding:24px 32px 0; font-size:15px; line-height:24px; color:#333333;">
            <p style="margin:0 0 8px; font-weight:bold; color:#0E4B4B;">Petunjuk pelaksanaan:</p>
            <ul style="margin:0; padding-left:20px;">
                @foreach ($instructions as $instruction)
                    <li style="margin:0 0 6px;">{{ $instruction }}</li>
                @endforeach
            </ul>
        </td>
    </tr>

    {{-- Closing --}}
    <tr>
        <td style="padding:24px 32px 0; font-size:15px; line-height:24px; color:#333333;">
            <p style="margin:0 0 16px;">Atas perhatian dan kerja samanya, kami ucapkan terima kasih.</p>
            <p style="margin:0;">Hormat kami,</p>
            <p style="margin:0; font-weight:bold; color:#0E4B4B;">Rekrutmen First Resources Group</p>
        </td>
    </tr>
@endsection
