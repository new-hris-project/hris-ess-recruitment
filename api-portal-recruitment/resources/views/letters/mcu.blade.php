{{-- Surat pengantar MCU (App\Support\McuLetter::content). Rendered by dompdf: tables for layout, core fonts only. --}}
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Surat MCU {{ $nomor }}</title>
<style>
    @page { margin: 26px 58px 36px 58px; }
    body { font-family: Helvetica, Arial, sans-serif; font-size: 10.5pt; line-height: 1.35; color: #000; }
    p { margin: 0 0 10px 0; }
    .serif { font-family: 'Times New Roman', Times, serif; }
    table { border-collapse: collapse; }
    .kop { width: 100%; }
    .kop td { vertical-align: middle; }
    .kop .logo { width: 72px; padding-right: 10px; }
    .kop .logo img { width: 66px; }
    .kop .pt { font-family: 'Times New Roman', Times, serif; font-size: 24pt; font-weight: bold; text-align: center; letter-spacing: 0.5px; }
    .kop-alamat { margin: 2px auto 0 auto; font-size: 9.5pt; line-height: 1.25; }
    .kop-alamat td { vertical-align: top; padding: 0; }
    .kop-alamat .kota { font-weight: bold; white-space: nowrap; padding-right: 6px; }
    .kop-alamat .colon { font-weight: bold; padding-right: 4px; }
    .rule-thick { border-top: 3px solid #000; margin-top: 8px; }
    .rule-thin { border-top: 1px solid #000; margin-top: 2px; margin-bottom: 18px; }
    .row { width: 100%; margin-bottom: 16px; }
    .row td { padding: 0; }
    .right { text-align: right; }
    .bold { font-weight: bold; }
    .underline { text-decoration: underline; }
    .kandidat { margin: 0 0 10px 40px; font-weight: bold; }
    ul { margin: 0 0 10px 0; padding-left: 46px; list-style-type: circle; }
    li { font-style: italic; margin-bottom: 1px; }
    .balasan { text-align: center; font-weight: bold; margin-bottom: 14px; }
    .sistem { font-style: italic; color: #555; font-size: 9pt; margin: 6px 0 14px 0; }
    .note { font-size: 10pt; }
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

    <table class="row serif">
        <tr>
            <td>{{ $nomor }}</td>
            <td class="right">{{ $tempat }}, {{ $tanggal }}</td>
        </tr>
    </table>

    <p>
        <span class="bold">{{ $lab['nama'] }}</span>
    </p>

    <p>Perihal:&nbsp; <span class="bold underline">Pemeriksaan Kesehatan</span></p>

    <p>Dengan hormat,</p>

    <p>Bersama ini kami mohon bantuan Ibu/Bapak untuk dapat melakukan pemeriksaan kesehatan terhadap calon karyawan kami
        pada <span class="bold">{{ $tanggal_mcu }}</span> atas nama :</p>

    <p class="kandidat">1.&nbsp;&nbsp; {{ $kandidat['nama'] }} ({{ $kandidat['jenis_kelamin'] }}, {{ $kandidat['usia'] }} tahun)</p>

    <p>Adapun pemeriksaan-pemeriksaan kesehatan yang dilakukan adalah sebagai berikut dengan tarif yang sudah disepakati bersama:</p>

    <ul>
        @foreach ($pemeriksaan as $item)
            <li>{{ $item }}</li>
        @endforeach
    </ul>

    <p>Kami mohon agar hasil kesimpulan dan pemeriksaan yang bersangkutan, berikut dengan tagihan biaya pemeriksaan kesehatan
        tersebut mohon dapat segera disampaikan kepada kami di alamat :</p>

    <div class="balasan">
        {{ $alamat_balasan['perusahaan'] }}<br>
        {!! nl2br(e($alamat_balasan['alamat'])) !!}
        @if ($atasan)
            <br>Up: {{ $atasan['nama'] }}@if ($atasan['jabatan']) ({{ $atasan['jabatan'] }})@endif
        @endif
    </div>

    <p>
        @if ($email)
            Mohon untuk hasil <i>soft-copy</i> dapat dikirimkan ke email <span class="bold underline">{{ $email }}</span><br>
        @endif
        Demikian yang kami sampaikan dan terima kasih atas kerjasamanya.
    </p>

    <p style="margin-bottom: 0;">Hormat kami,</p>
    <p class="sistem">Surat ini dibuat secara otomatis oleh sistem (HRIS) dan sah tanpa tanda tangan.</p>
    @if ($atasan)
        <p>
            <span class="bold underline">{{ $atasan['nama'] }}</span>
            @if ($atasan['jabatan'])<br>{{ $atasan['jabatan'] }}@endif
        </p>
    @endif

    <p class="note"><span class="bold">Note</span>: Mohon invoice pembayaran dikirimkan selambat-lambatnya 2 bulan dari tanggal MCU.
        Apabila melebihi batas waktu tersebut, kami tidak bertanggung jawab untuk melakukan pembayaran. Terima kasih.</p>
</body>
</html>
