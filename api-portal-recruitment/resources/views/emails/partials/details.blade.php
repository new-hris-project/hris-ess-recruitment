{{-- A label => value table row for the email layout. Expects $details. --}}
<!--suppress HtmlDeprecatedAttribute: width, align, valign, cellpadding, cellspacing and border are kept for Outlook and other email clients -->
<tr>
    <td style="padding:16px 32px 8px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"
               style="border:1px solid #E1E6E6; border-radius:4px; font-size:14px;">
            @foreach ($details as $label => $value)
                <tr>
                    <td width="35%" valign="top"
                        style="padding:10px 14px; background-color:#F7F9F9; color:#0E4B4B; font-weight:bold; border-bottom:1px solid #E1E6E6;">
                        {{ $label }}
                    </td>
                    <td valign="top"
                        style="padding:10px 14px; color:#333333; border-bottom:1px solid #E1E6E6;">
                        {!! nl2br(e($value)) !!}
                    </td>
                </tr>
            @endforeach
        </table>
    </td>
</tr>
