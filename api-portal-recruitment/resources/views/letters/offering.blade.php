{{-- Offering letter (App\Support\OfferingLetter::content), layout of the sample "Offering Letter.docx". Rendered by dompdf: tables for layout, core fonts only. --}}
@php($no = 0)
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Offering Letter {{ $kandidat }}</title>
<style>
    @page { margin: 26px 58px 40px 58px; }
    body { font-family: Helvetica, Arial, sans-serif; font-size: 10pt; line-height: 1.35; color: #000; }
    p { margin: 0 0 10px 0; }
    table { border-collapse: collapse; }
    .kop { width: 100%; }
    .kop td { vertical-align: middle; }
    .kop .logo { width: 72px; padding-right: 10px; }
    .kop .logo img { width: 66px; }
    .kop .pt { font-family: 'Times New Roman', Times, serif; font-size: 22pt; font-weight: bold; text-align: center; letter-spacing: 0.5px; }
    .kop-alamat { margin: 2px auto 0 auto; font-size: 9pt; line-height: 1.25; }
    .kop-alamat td { vertical-align: top; padding: 0; }
    .kop-alamat .kota { font-weight: bold; white-space: nowrap; padding-right: 6px; }
    .kop-alamat .colon { font-weight: bold; padding-right: 4px; }
    .rule-thick { border-top: 3px solid #000; margin-top: 8px; }
    .rule-thin { border-top: 1px solid #000; margin-top: 2px; margin-bottom: 16px; }
    .bold { font-weight: bold; }
    .re { font-weight: bold; text-decoration: underline; margin: 12px 0; }
    .terms { width: 100%; margin: 4px 0 10px 0; }
    .terms td { vertical-align: top; padding: 2px 0; }
    .terms .no { width: 26px; }
    .terms .label { width: 190px; }
    .terms .colon { width: 12px; }
    .terms .head td { font-weight: bold; text-decoration: underline; padding-top: 8px; }
    .sign { width: 100%; margin-top: 18px; }
    .sign td { width: 50%; vertical-align: top; }
    .sign .space { height: 70px; }
    .sign .space img { max-height: 66px; max-width: 180px; }
    .sign .name { font-weight: bold; text-decoration: underline; }
</style>
</head>
<body>
    <table class="kop">
        <tr>
            @if ($kop['logo'])
                <td class="logo"><img src="{{ $kop['logo'] }}" alt=""></td>
            @endif
            <td>
                <div class="pt">{{ $kop['perusahaan'] }}</div>
                @if ($kop['alamat'])
                    <table class="kop-alamat">
                        @foreach ($kop['alamat'] as [$kota, $alamat])
                            <tr>
                                <td class="kota">{{ $kota }}</td>
                                <td class="colon">:</td>
                                <td>{!! nl2br(e($alamat)) !!}</td>
                            </tr>
                        @endforeach
                    </table>
                @endif
            </td>
        </tr>
    </table>
    <div class="rule-thick"></div>
    <div class="rule-thin"></div>

    <p>{{ $tanggal }}</p>
    <p class="bold">{{ $kandidat }}</p>

    <p class="re">Re: Offer of Employment</p>

    <p>We are pleased to offer you employment with {{ $perusahaan }}. Your basic compensation and benefit package is highlighted as follows:</p>

    <table class="terms">
        @foreach ($utama as [$label, $values])
            @php($no++)
            @foreach ($values as $i => $value)
                <tr>
                    <td class="no">{{ $i === 0 ? $no . '.' : '' }}</td>
                    <td class="label">{{ $i === 0 ? $label : '' }}</td>
                    <td class="colon">{{ $i === 0 ? ':' : '' }}</td>
                    <td>{{ $value }}</td>
                </tr>
            @endforeach
        @endforeach

        <tr class="head"><td></td><td colspan="3">Cash Benefits</td></tr>
        @foreach ($cash as [$label, $values])
            @php($no++)
            @foreach ($values as $i => $value)
                <tr>
                    <td class="no">{{ $i === 0 ? $no . '.' : '' }}</td>
                    <td class="label">{{ $i === 0 ? $label : '' }}</td>
                    <td class="colon">{{ $i === 0 ? ':' : '' }}</td>
                    <td>{{ $value }}</td>
                </tr>
            @endforeach
        @endforeach

        @if ($in_kind)
            <tr class="head"><td></td><td colspan="3">Benefits in Kind</td></tr>
            @foreach ($in_kind as [$label, $values])
                @php($no++)
                @foreach ($values as $i => $value)
                    <tr>
                        <td class="no">{{ $i === 0 ? $no . '.' : '' }}</td>
                        <td class="label">{{ $i === 0 ? $label : '' }}</td>
                        <td class="colon">{{ $i === 0 ? ':' : '' }}</td>
                        <td>{{ $value }}</td>
                    </tr>
                @endforeach
            @endforeach
        @endif
    </table>

    <p>All other terms and conditions pertaining to the employment are as per our company regulations. Please indicate your
        acceptance to the offer by signing this initial letter and return it to us. A full employment agreement will be forwarded
        to you once we receive your acceptance.</p>

    <table class="sign">
        <tr>
            <td>Offered by,</td>
            <td>Accepted by,</td>
        </tr>
        <tr>
            <td class="space">@if ($ttd)<img src="{{ $ttd }}" alt="">@endif</td>
            <td class="space"></td>
        </tr>
        <tr>
            <td class="name">{{ $penandatangan['nama'] }}</td>
            <td class="name">{{ $kandidat }}</td>
        </tr>
        <tr>
            <td>{{ $penandatangan['jabatan'] }}</td>
            <td>Incumbent</td>
        </tr>
    </table>
</body>
</html>
