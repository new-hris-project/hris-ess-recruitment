{{--
    First Resources' email layout (api-employee-self-service's emails.ess): logo header, white card, footer. Used by
    emails.recruitment and emails.psikotes-invitation. A view sets @section('title'), @section('content') (table rows inside the
    card) and may replace @section('footer').
--}}
<!DOCTYPE html>
<!--suppress HtmlDeprecatedAttribute: width, align, valign, cellpadding, cellspacing and border are kept for Outlook and other email clients -->
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title')</title>
</head>
<body style="margin:0; padding:0; background-color:#F2F4F4; font-family:Arial, Helvetica, sans-serif; color:#333333;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F2F4F4;">
    <tr>
        <td align="center" style="padding:24px 12px;">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"
                   style="width:100%; max-width:600px; background-color:#FFFFFF; border-radius:6px; overflow:hidden;">

                {{-- Header --}}
                <tr>
                    <td align="center" style="background-color:#0E4B4B; padding:24px 24px 20px;">
                        <img src="{{ $message->embed(resource_path('images/logo.png')) }}" alt="First Resources Ltd"
                             width="80" style="display:block; width:80px; height:auto; border:0;">
                    </td>
                </tr>
                <tr>
                    <td style="background-color:#5BA235; height:4px; font-size:0; line-height:0;">&nbsp;</td>
                </tr>

                {{-- Title --}}
                <tr>
                    <td style="padding:32px 32px 8px;">
                        <h1 style="margin:0; font-size:20px; line-height:28px; color:#0E4B4B; font-weight:bold;">
                            @yield('title')
                        </h1>
                    </td>
                </tr>

                @yield('content')

                <tr><td style="height:32px; font-size:0; line-height:0;">&nbsp;</td></tr>

                {{-- Footer --}}
                <tr>
                    <td align="center" style="background-color:#0E4B4B; padding:20px 32px; font-size:12px; line-height:18px; color:#CFE3E3;">
                        <strong style="color:#FFFFFF;">First Resources Ltd</strong><br>
                        @section('footer')
                            Email ini dikirim otomatis, mohon tidak membalas.
                        @show
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
