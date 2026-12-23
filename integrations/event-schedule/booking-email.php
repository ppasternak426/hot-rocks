<?php
declare(strict_types=1);

// All money values are integer pence. The event supplies local time in Europe/London.
function bookingEmail(string $kind, array $data, bool $sample = false): array
{
    [$subject, $title, $intro] = match ($kind) {
        'Confirmed' => ['Your booking is confirmed', 'You’re booked in', 'Your booking is confirmed. We look forward to welcoming you to The Hot Rocks Sauna.'],
        'Changed' => ['Your booking has changed', 'Your updated booking', 'Your booking has changed. Please use the new details below in place of your previous confirmation.'],
        'Reminder' => ['Your sauna session is coming up', 'See you soon', 'Your session at The Hot Rocks Sauna starts within 24 hours. Here’s what to bring.'],
        'Cancelled' => ['Your booking has been cancelled', 'Booking cancelled', 'Your booking for the session below has been cancelled.'],
    };
    $cancelled = $kind === 'Cancelled';
    $site = 'https://thehotrockssauna.co.uk';
    $maps = 'https://maps.app.goo.gl/Mz3J9SMMD7jswdA46';
    $address = '2 Derryola Bridge Road, Aghalee, Craigavon, Northern Ireland BT67 0DJ';
    $escape = static fn($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $money = static fn(int $p) => '£'.number_format($p / 100, 2, '.', ',');
    $start = DateTimeImmutable::createFromInterface($data['start']);
    $minutes = (int) $data['minutes'];
    $end = $start->modify("+$minutes minutes");
    $name = trim((string) $data['name']);
    $greeting = $name === '' ? 'Hello,' : 'Dear '.$name.',';
    $details = [
        'Session' => $data['service'],
        'Date' => $start->format('l, j F Y'),
        'Time' => $start->format('H:i').' – '.$end->format('H:i T').' ('.$minutes.' min)',
        'Guests' => $data['guests'],
        'Location' => 'Lough Neagh',
        'Reference' => $data['reference'],
    ];
    $total = $data['total'];
    $paid = $data['paid'];
    $payment = [];
    if (($data['discount'] ?? 0) > 0) {
        $payment['Original price'] = $money($total + $data['discount']);
        $payment['Discount'] = '−'.$money($data['discount']);
    }
    $payment['Total price'] = $money($total);
    $payment['Already paid'] = $money($paid);
    if (!$cancelled && !isset($data['refund'])) {
        $payment['Left to pay'] = $money(max(0, $total - $paid));
    }
    if (isset($data['refund'])) {
        $payment['Refunded'] = $money($data['refund']['paidBack']);
        if ($data['refund']['pending'] > 0) {
            $payment['Refund pending'] = $money($data['refund']['pending']);
        }
    }
    if (!$cancelled || $paid > 0) {
        $payment['Payment method'] = $data['method'];
    }
    $items = [
        'Three towels' => 'One to sit on in the sauna for hygiene, one to dry off between the sauna and cold plunge, and one for after your session. Spare towels cost £2 each.',
        'Water' => 'Bring water to stay hydrated throughout your visit.',
        'Flip-flops, sliders or Crocs' => 'Wear them outdoors and when walking between the sauna, the lough and the cold plunge.',
        'Swimwear' => 'Choose swimwear without metal fasteners. They can get very hot and may cause burns.',
        'A dry robe or overcoat' => 'Bring a warm layer to wear outside the sauna.',
    ];
    $notice = $sample ? 'TEST ONLY · Sample details. No booking or payment was made.' : '';
    $subject = ($sample ? '[TEST] ' : '').$subject;
    $text = ($sample ? $notice."\n\n" : '').$greeting."\n\n".$intro."\n";
    $body = '';
    foreach ([$cancelled ? 'Cancelled session' : 'Your booking' => $details, 'Payment information' => $payment] as $heading => $rows) {
        $text .= "\n$heading\n";
        $body .= '<h2 style="font:normal 25px/1.2 Georgia,serif;margin:26px 0 10px">'.$heading.'</h2><table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;table-layout:fixed">';
        foreach ($rows as $label => $value) {
            $text .= "$label: $value\n";
            $cell = 'padding:9px 0;border-bottom:1px solid #d9cdbb;vertical-align:top;font:15px/1.45 Arial,sans-serif;overflow-wrap:anywhere;word-break:break-word';
            $body .= '<tr><th scope="row" align="left" width="40%" style="'.$cell.';color:#543d32">'.$label.'</th><td align="right" style="'.$cell.';font-weight:bold">'.$escape($value).'</td></tr>';
        }
        $body .= '</table>';
    }
    if (!$cancelled) {
        $arrival = 'Please arrive at least 10 minutes early to get ready.';
        $text .= "\nLocation\n$address\n$maps\n\n$arrival\n\nWhat to bring\n";
        $body .= '<h2 style="font:normal 25px Georgia,serif;margin:28px 0 10px">Getting here</h2>'.$address.
            '<p><a style="display:inline-block;background:#543d32;color:#fff4dc;text-decoration:none;padding:13px 20px;border-radius:4px" href="'.$maps.'">Get directions on Google Maps</a></p><strong>'.$arrival.'</strong><h2 style="font:normal 25px Georgia,serif;margin:28px 0 10px">What to bring</h2>';
        foreach ($items as $item => $description) {
            $text .= "\n$item — $description\n";
            $body .= '<p style="margin:14px 0"><strong>'.$item.'</strong><br>'.$description.'</p>';
        }
        $text .= "\nBefore your first visit, read our FAQ: $site/first-visit/#faq\nPlease review our terms and conditions: $site/terms/\n";
        $body .= '<p>Before your first visit, read our <a href="'.$site.'/first-visit/#faq" style="color:#543d32">FAQ</a> to learn how to use the sauna. Please also review our <a href="'.$site.'/terms/" style="color:#543d32">terms and conditions</a>.</p>';
    }
    $help = $cancelled ? 'Questions about your cancellation or a refund?' : 'Any questions?';
    $signoff = $cancelled ? 'We hope to welcome you another time.' : 'See you soon!';
    $text .= "\n$help Email contact@thehotrockssauna.co.uk or visit $site/visit/#contact\n\n$signoff\nThe Hot Rocks Sauna team\n$site";
    $html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;background:#e9dbc4;color:#2b1d17"><table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td align="center">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background:#faf4e9;color:#2b1d17">
<tr><td align="center" bgcolor="#2b1d17" style="padding:24px 12px;color:#ebbf75;font:14px/1.6 Arial,sans-serif">
<a href="'.$site.'/"><img src="'.$site.'/apple-touch-icon.png" width="90" height="90" alt="The Hot Rocks Sauna" style="border:0;color:#ebbf75"></a>
<div style="letter-spacing:3px;font-size:12px">LOUGH NEAGH</div>
<h1 style="font:normal 34px/1.2 Georgia,serif;color:#faf4e9;margin:12px 0 4px">'.$title.'</h1></td></tr>
<tr><td style="padding:24px 6%;font:16px/1.55 Arial,sans-serif">'.($sample ? '<p style="color:#783d16"><strong>'.$notice.'</strong></p>' : '').
$escape($greeting).'<p>'.$intro.'</p>'.$body.
'<p style="border-top:1px solid #c8b8a1;padding-top:20px">'.$help.' Email <a style="color:#543d32" href="mailto:contact@thehotrockssauna.co.uk">contact@thehotrockssauna.co.uk</a> or <a style="color:#543d32" href="'.$site.'/visit/#contact">get in touch</a>.</p>'.
$signoff.'<br><strong>The Hot Rocks Sauna team</strong></td></tr>
<tr><td align="center" bgcolor="#2b1d17" style="padding:20px;font:15px Arial,sans-serif"><a style="color:#ebbf75" href="'.$site.'/">thehotrockssauna.co.uk</a></td></tr>
</table></td></tr></table></body></html>';
    return compact('subject', 'text', 'html');
}
