<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Employee Pay Slip</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #111; }
        h1 { text-align: center; font-size: 16px; letter-spacing: 1px; margin: 0 0 18px; }
        table { border-collapse: collapse; }
        .info td { padding: 2px 0; vertical-align: top; }
        .info td.label { width: 90px; }
        .slip { width: 100%; margin-top: 14px; border: 1px solid #1f3a6e; }
        .slip th { background: #cfd8f2; border: 1px solid #1f3a6e; padding: 6px; font-size: 10px; }
        .slip td { border: 1px solid #1f3a6e; padding: 6px; height: 14px; }
        .num { text-align: right; width: 70px; }
        .total td { font-weight: bold; }
        .net { width: 100%; margin-top: 8px; }
        .net td { padding: 6px; font-weight: bold; }
        .net .box { background: #cfd8f2; border: 1px solid #1f3a6e; }
        .foot { margin-top: 26px; }
        .foot td { padding: 4px 0; vertical-align: top; }
        .foot td.label { width: 110px; }
        .sign { height: 40px; }
    </style>
</head>
<body>
@php
    $fmt = fn (int $n): string => number_format($n, 0, ',', '.');
    $income = $payslip['income'];
    $deduction = $payslip['deduction'];
    $rows = max($rows, 6);
@endphp
<h1>EMPLOYEE PAY SLIP</h1>

<table class="info">
    <tr><td class="label">Period</td><td>: {{ $periode }}</td></tr>
    <tr><td class="label">Employee Name</td><td>: {{ $name }}</td></tr>
    <tr><td class="label">Position</td><td>: {{ $position }}</td></tr>
    <tr><td class="label">Employee ID</td><td>: {{ $nik }}</td></tr>
    <tr><td class="label">Department</td><td>: {{ $department }}</td></tr>
</table>

<table class="slip">
    <tr>
        <th style="width: 30%">Earning</th>
        <th class="num">Amount (IDR)</th>
        <th style="width: 30%">Deductions</th>
        <th class="num">Amount (IDR)</th>
    </tr>
    @for ($i = 0; $i < $rows; $i++)
        <tr>
            <td>{{ $income[$i]['nama'] ?? '' }}</td>
            <td class="num">{{ isset($income[$i]) ? $fmt($income[$i]['upah']) : '' }}</td>
            <td>{{ $deduction[$i]['nama'] ?? '' }}</td>
            <td class="num">{{ isset($deduction[$i]) ? $fmt($deduction[$i]['upah']) : '' }}</td>
        </tr>
    @endfor
    <tr class="total">
        <td>Gross Income Total</td>
        <td class="num">{{ $fmt($payslip['total_income']) }}</td>
        <td>Total Deductions</td>
        <td class="num">{{ $fmt($payslip['total_deduction']) }}</td>
    </tr>
</table>

<table class="net">
    <tr>
        <td style="width: 50%"></td>
        <td class="box">Net Salary</td>
        <td class="box num">{{ $fmt($payslip['total_thp']) }}</td>
    </tr>
</table>

<table class="foot">
    <tr><td class="label">Payment Method</td><td>: {{ $bank }}</td></tr>
    <tr><td class="label">Payment Date</td><td>: {{ $paymentDate }}</td></tr>
    <tr><td class="label sign">HR Signature</td><td class="sign">:</td></tr>
    <tr><td class="label sign">Employee Signature</td><td class="sign">:</td></tr>
</table>
</body>
</html>
