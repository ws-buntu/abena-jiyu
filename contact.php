<?php
error_reporting(0);
header('Content-Type: application/json');

$client_ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN';
$logs_dir = __DIR__ . '/logs';
$banned_file = $logs_dir . '/banned_ips.json';
$attempts_file = $logs_dir . '/failed_attempts.json';
$current_time = time();

if (!is_dir($logs_dir)) {
    mkdir($logs_dir, 0755, true);
}

if (file_exists($banned_file)) {
    $banned_data = json_decode(file_get_contents($banned_file), true) ?: [];
    $updated = false;
    foreach ($banned_data as $ip => $expiry) {
        if ($current_time > $expiry) {
            unset($banned_data[$ip]);
            $updated = true;
        }
    }
    if ($updated) {
        file_put_contents($banned_file, json_encode($banned_data, JSON_PRETTY_PRINT), LOCK_EX);
    }

    if ($client_ip && isset($banned_data[$client_ip]) && $current_time <= $banned_data[$client_ip]) {
        $remaining_hours = ceil(($banned_data[$client_ip] - $current_time) / 3600);
        http_response_code(403);
        echo json_encode([
            "status" => "error", 
            "message" => "Access denied. Your IP is temporarily restricted due to multiple failed security checks. Please try again in about " . $remaining_hours . " hours."
        ]);
        exit;
    }
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $name    = strip_tags(trim($_POST["name"] ?? ''));
    $email   = filter_var(trim($_POST["email"] ?? ''), FILTER_SANITIZE_EMAIL);
    $message = trim($_POST["message"] ?? '');
    $token   = $_POST["g-recaptcha-response"] ?? '';
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'UNKNOWN';

    $secret_key = 'YOUR_SECRET_KEY';
    $verify_url = 'https://www.google.com/recaptcha/api/siteverify';
    
    $data = [
        'secret' => $secret_key,
        'response' => $token,
        'remoteip' => $client_ip
    ];

    $options = [
        'http' => [
            'header' => "Content-type: application/x-www-form-urlencoded\r\n",
            'method' => 'POST',
            'content' => http_build_query($data)
        ]
    ];
    
    $context  = stream_context_create($options);
    $response = file_get_contents($verify_url, false, $context);
    $result_json = json_decode($response);

    if (!$result_json->success || $result_json->score < 0.5) {
        $score = $result_json->score ?? 0.0;
        $iso_time = date('Y-m-d H:i:s', $current_time);

        $audit_file = $logs_dir . '/security_audit.csv';
        $file_exists = file_exists($audit_file);
        $fp = fopen($audit_file, 'a');
        if ($fp) {
            if (!$file_exists) {
                fputcsv($fp, ['Timestamp', 'IP Address', 'Attempted Email', 'reCAPTCHA Score', 'User Agent']);
            }
            fputcsv($fp, [$iso_time, $client_ip, $email, $score, $user_agent]);
            fclose($fp);
        }

        $attempts_data = file_exists($attempts_file) ? json_decode(file_get_contents($attempts_file), true) : [];
        $cutoff = $current_time - 86400;
        
        if (isset($attempts_data[$client_ip])) {
            $attempts_data[$client_ip] = array_filter($attempts_data[$client_ip], fn($t) => $t > $cutoff);
        } else {
            $attempts_data[$client_ip] = [];
        }

        $attempts_data[$client_ip][] = $current_time;
        file_put_contents($attempts_file, json_encode($attempts_data, JSON_PRETTY_PRINT), LOCK_EX);

        if (count($attempts_data[$client_ip]) >= 3) {
            $banned_data = file_exists($banned_file) ? (json_decode(file_get_contents($banned_file), true) ?: []) : [];
            $ban_expiry = $current_time + 86400;
            
            if (!isset($banned_data[$client_ip]) || $banned_data[$client_ip] < $ban_expiry) {
                $banned_data[$client_ip] = $ban_expiry;
                file_put_contents($banned_file, json_encode($banned_data, JSON_PRETTY_PRINT), LOCK_EX);

                $alert_recipient = "support@schwak-it.org";
                $alert_subject   = "🚨 Security Alert: IP Temporarily Banned for 24 Hours";
                $alert_body      = "An IP address has been automatically banned for 24 hours after triggering 3 failed reCAPTCHA attempts.\n\nIP Address: " . $client_ip . "\nBan Expires: " . date('Y-m-d H:i:s', $ban_expiry) . "\nUser Agent: " . $user_agent;
                $alert_headers   = "From: Abena-Jiyu Security Bot <support@schwak-it.org>\r\nReply-To: support@schwak-it.org\r\n";

                @mail($alert_recipient, $alert_subject, $alert_body, $alert_headers);
            }
        }

        http_response_code(403);
        echo json_encode(["status" => "error", "message" => "Security verification failed. Access denied."]);
        exit;
    }

    if (empty($name) || empty($message) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Please complete all fields with valid information."]);
        exit;
    }

    $recipient = "support@schwak-it.org";
    $subject   = "New Inquiry from " . $name;
    $email_content = "Name: $name\nEmail: $email\nIP: $client_ip\n\nMessage:\n$message\n";
    $email_headers = "From: $name <$email>\r\nReply-To: $email\r\n";

    if (mail($recipient, $subject, $email_content, $email_headers)) {
        http_response_code(200);
        echo json_encode(["status" => "success", "message" => "Thank you! Your message has been sent."]);
    } else {
        http_response_code(500);
        echo json_encode(["status" => "error", "message" => "Failed to send email."]);
    }
} else {
    http_response_code(403);
    echo json_encode(["status" => "error", "message" => "Forbidden."]);
}
