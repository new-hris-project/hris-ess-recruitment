{{-- The green button with the link written out under it, for the email layout. Expects $actionUrl and $actionText. --}}
<!--suppress HtmlDeprecatedAttribute: width, align, valign, cellpadding, cellspacing and border are kept for Outlook and other email clients -->
<tr>
    <td align="center" style="padding:24px 32px 8px;">
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="display:inline-table;">
            <tr>
                <td align="center" style="background-color:#5BA235; border-radius:4px;">
                    <a href="{{ $actionUrl }}" target="_blank"
                       style="display:inline-block; padding:12px 28px; font-size:15px; font-weight:bold; color:#FFFFFF; text-decoration:none;">
                        {{ $actionText }}
                    </a>
                </td>
            </tr>
        </table>
    </td>
</tr>
<tr>
    <td style="padding:12px 32px 0; font-size:12px; line-height:18px; color:#777777; text-align:center;">
        Jika tombol tidak berfungsi, salin tautan ini ke browser Anda:<br>
        <a href="{{ $actionUrl }}" style="color:#0E4B4B; word-break:break-all;">{{ $actionUrl }}</a>
    </td>
</tr>
