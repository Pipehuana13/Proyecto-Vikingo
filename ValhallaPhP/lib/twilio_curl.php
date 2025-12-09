<?php

function normalize_whatsapp_number($raw, $default_country = '+56') {
    $v = preg_replace('/[^\d\+]/', '', $raw);
    if ($v === '') return '';
    if ($v[0] !== '+') $v = $default_country . $v;
    return '+' . ltrim($v, '+');
}

/**
 * Enviar WhatsApp usando ContentSid + ContentVariables (PLANTILLA).
 *
 * @return array respuesta JSON de Twilio
 */
function send_whatsapp_text_via_twilio_curl(
    string $accountSid,
    string $authToken,
    string $from,
    string $to,
    string $body
) {
    $url = "https://api.twilio.com/2010-04-01/Accounts/$accountSid/Messages.json";

    $data = http_build_query([
        'From' => $from,
        'To'   => "whatsapp:$to",
        'Body' => $body,
    ]);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $data,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD        => "$accountSid:$authToken",
        CURLOPT_SSL_VERIFYPEER => false
    ]);

    $response = curl_exec($ch);
    if ($response === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new Exception("cURL error: $err");
    }

    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $json = json_decode($response, true);

    if ($code < 200 || $code >= 300) {
        $msg  = $json['message'] ?? $response;
        $codeE = $json['code'] ?? '?';
        throw new Exception("Twilio error #$codeE: $msg");
    }

    return $json;
}
