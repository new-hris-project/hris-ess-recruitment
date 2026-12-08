@extends('approval.layout')
@section('title', __('email.approval.reject'))
@section('content')
    <h1>{{ __('email.approval.page.reject_heading', ['what' => preg_replace('/^(Approval needed|Perlu persetujuan): /', '', $title)]) }}</h1>
    <table>
        @foreach ($details as $label => $value)
            <tr><td>{{ $label }}</td><td>{!! nl2br(e($value)) !!}</td></tr>
        @endforeach
    </table>
    <form method="POST" action="">
        @csrf
        <label for="reason"><strong>{{ __('email.approval.page.reason_label') }}</strong></label>
        @if ($error)
            <p class="error">{{ $error }}</p>
        @endif
        <textarea id="reason" name="reason" required>{{ old('reason') }}</textarea>
        <p><button type="submit" class="btn btn-reject">{{ __('email.approval.reject') }}</button></p>
    </form>
@endsection
