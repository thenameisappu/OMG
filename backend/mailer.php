<?php
// Centralized Mailer Helper with SMTP, Native PHP mail() Fallback, and Dynamic HTML Email Templates
require_once __DIR__ . '/config.php';

function getSmtpConfig()
{
    return [
        'host' => omgGetEnv('SMTP_HOST'),
        'port' => (int) (omgGetEnv('SMTP_PORT', '587')),
        'user' => omgGetEnv('SMTP_USER'),
        'pass' => omgGetEnv('SMTP_PASS'),
        'from' => omgGetEnv('SMTP_FROM', 'no-reply@ohmygudness.in'),
        'reply_to' => omgGetEnv('SMTP_REPLY_TO', 'info@ohmygudness.in'),
        'from_name' => omgGetEnv('SMTP_FROM_NAME', 'OH MY GUDNESS'),
        'secure' => strtolower(omgGetEnv('SMTP_SECURE', 'tls'))
    ];
}

function getAdminNotificationEmails()
{
    $raw = omgGetEnv('ADMIN_NOTIFICATION_EMAIL') ?: omgGetEnv('ADMIN_EMAIL', 'info@ohmygudness.in');
    $list = array_filter(array_map('trim', explode(',', $raw)), function ($email) {
        return filter_var($email, FILTER_VALIDATE_EMAIL);
    });
    return !empty($list) ? array_values($list) : ['info@ohmygudness.in'];
}

/**
 * Sends HTML Email using SMTP socket client or native PHP mail() fallback
 */
function sendEmail($to, $subject, $htmlBody)
{
    $GLOBALS['OMG_LAST_MAIL_ERROR'] = '';
    $config = getSmtpConfig();

    // 1. Try sending via SMTP socket if credentials exist
    if (!empty($config['host']) && !empty($config['user']) && !empty($config['pass'])) {
        try {
            $smtpResult = sendViaSmtpSocket($to, $subject, $htmlBody, $config);
            if ($smtpResult) {
                return true;
            }
        } catch (Exception $e) {
            $GLOBALS['OMG_LAST_MAIL_ERROR'] = $e->getMessage();
            error_log("SMTP Mail send failed: " . $e->getMessage());
        }
    } else {
        $GLOBALS['OMG_LAST_MAIL_ERROR'] = 'SMTP credentials (SMTP_HOST, SMTP_USER, SMTP_PASS) are not configured; fell back to PHP mail().';
    }

    // 2. Fallback to native PHP mail() function
    $fromHeader = !empty($config['from_name'])
        ? '=?UTF-8?B?' . base64_encode($config['from_name']) . '?= <' . $config['from'] . '>'
        : $config['from'];
    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $replyTo = !empty($config['reply_to']) ? $config['reply_to'] : $config['from'];
    $domain = isset($_SERVER['HTTP_HOST']) ? preg_replace('/^www\./', '', $_SERVER['HTTP_HOST']) : 'ohmygudness.in';
    $msgId = '<' . md5(uniqid((string)microtime(true), true)) . '@' . $domain . '>';

    $headers = "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    $headers .= "From: {$fromHeader}\r\n";
    $headers .= "Reply-To: {$replyTo}\r\n";
    $headers .= "Message-ID: {$msgId}\r\n";
    $headers .= "Auto-Submitted: auto-generated\r\n";
    $headers .= "X-Auto-Response-Suppress: All\r\n";
    $headers .= "X-Mailer: OMG System Mailer 2.0\r\n";

    $mailOk = @mail($to, $encodedSubject, $htmlBody, $headers, "-f" . $config['from']);
    if (!$mailOk && empty($GLOBALS['OMG_LAST_MAIL_ERROR'])) {
        $GLOBALS['OMG_LAST_MAIL_ERROR'] = 'PHP mail() returned false.';
    }
    return $mailOk;
}

/**
 * Socket-based SMTP Client (supports SSL port 465 & TLS port 587 without external libraries)
 */
function sendViaSmtpSocket($to, $subject, $htmlBody, $config)
{
    $host = $config['host'];
    $port = $config['port'];
    $user = $config['user'];
    $pass = $config['pass'];
    $from = $config['from'];
    $replyTo = !empty($config['reply_to']) ? $config['reply_to'] : $from;
    $fromName = $config['from_name'];

    $useSsl = ($config['secure'] === 'ssl' || $port === 465);
    $prefix = $useSsl ? 'ssl://' : '';
    $socketHost = $prefix . $host;

    $context = stream_context_create([
        'ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false,
            'allow_self_signed' => true
        ]
    ]);

    $socket = @stream_socket_client($socketHost . ':' . $port, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);
    if (!$socket) {
        throw new Exception("Could not connect to SMTP host {$host}:{$port} ({$errstr})");
    }

    $read = function () use ($socket) {
        $response = '';
        while ($str = fgets($socket, 515)) {
            $response .= $str;
            if (substr($str, 3, 1) === ' ')
                break;
        }
        return $response;
    };

    $send = function ($cmd) use ($socket, $read) {
        fputs($socket, $cmd . "\r\n");
        return $read();
    };

    $greeting = $read();
    if (strpos($greeting, '220') !== 0) {
        fclose($socket);
        throw new Exception("SMTP greeting failed: " . trim($greeting));
    }

    $ehloHost = gethostname() ?: 'localhost';
    $send("EHLO " . $ehloHost);

    // Only issue STARTTLS on non-SSL connections (e.g. port 587)
    if (!$useSsl && ($config['secure'] === 'tls' || $port === 587)) {
        $tlsRes = $send("STARTTLS");
        if (strpos($tlsRes, '220') !== 0) {
            fclose($socket);
            throw new Exception("STARTTLS failed: " . trim($tlsRes));
        }
        stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT);
        $send("EHLO " . $ehloHost);
    }

    $authRes = $send("AUTH LOGIN");
    if (strpos($authRes, '334') === 0) {
        $send(base64_encode($user));
        $passRes = $send(base64_encode($pass));
        if (strpos($passRes, '235') !== 0) {
            fclose($socket);
            throw new Exception("SMTP Authentication failed: " . trim($passRes));
        }
    } else {
        fclose($socket);
        throw new Exception("SMTP AUTH LOGIN rejected: " . trim($authRes));
    }

    $envelopeFrom = $from;
    $mailFromRes = $send("MAIL FROM: <{$envelopeFrom}>");
    if (strpos($mailFromRes, '250') !== 0 && $envelopeFrom !== $user && filter_var($user, FILTER_VALIDATE_EMAIL)) {
        // Fallback to SMTP_USER as envelope sender if server forbids alias in MAIL FROM
        $envelopeFrom = $user;
        $mailFromRes = $send("MAIL FROM: <{$envelopeFrom}>");
    }
    if (strpos($mailFromRes, '250') !== 0) {
        fclose($socket);
        throw new Exception("SMTP MAIL FROM rejected: " . trim($mailFromRes));
    }

    $rcptRes = $send("RCPT TO: <{$to}>");
    if (strpos($rcptRes, '250') !== 0 && strpos($rcptRes, '251') !== 0) {
        fclose($socket);
        throw new Exception("SMTP RCPT TO rejected ({$to}): " . trim($rcptRes));
    }

    $dataRes = $send("DATA");
    if (strpos($dataRes, '354') !== 0) {
        fclose($socket);
        throw new Exception("SMTP DATA command rejected: " . trim($dataRes));
    }

    $domain = isset($_SERVER['HTTP_HOST']) ? preg_replace('/^www\./', '', $_SERVER['HTTP_HOST']) : 'ohmygudness.in';
    $msgId = '<' . md5(uniqid((string)microtime(true), true)) . '@' . $domain . '>';
    $encodedFrom = !empty($fromName)
        ? '=?UTF-8?B?' . base64_encode($fromName) . '?= <' . $envelopeFrom . '>'
        : $envelopeFrom;
    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';

    $headers = "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    $headers .= "From: {$encodedFrom}\r\n";
    $headers .= "Reply-To: <{$replyTo}>\r\n";
    $headers .= "To: <{$to}>\r\n";
    $headers .= "Subject: {$encodedSubject}\r\n";
    $headers .= "Date: " . date('r') . "\r\n";
    $headers .= "Message-ID: {$msgId}\r\n";
    $headers .= "Auto-Submitted: auto-generated\r\n";
    $headers .= "X-Auto-Response-Suppress: All\r\n";
    $headers .= "X-Mailer: OMG System Mailer 2.0\r\n\r\n";

    $normalizedBody = preg_replace("/\r?\n/", "\r\n", $htmlBody);
    $normalizedBody = preg_replace('/^\./m', '..', $normalizedBody);

    $messageData = $headers . $normalizedBody . "\r\n.";
    $sendRes = $send($messageData);

    $send("QUIT");
    fclose($socket);

    if (strpos($sendRes, '250') !== 0) {
        throw new Exception("SMTP message delivery failed: " . trim($sendRes));
    }

    return true;
}

/**
 * Returns Default Dynamic Placeholders
 */
function getDefaultEmailPlaceholders()
{
    $baseUrl = getenv('BASE_URL') ?: (isset($_SERVER['HTTP_HOST']) ? 'https://' . $_SERVER['HTTP_HOST'] : 'https://ohmygudness.in');
    return [
        '{{APP_NAME}}' => getenv('APP_NAME') ?: 'OH MY GUDNESS',
        '{{SUPPORT_EMAIL}}' => getenv('SUPPORT_EMAIL') ?: 'info@ohmygudness.in',
        '{{WEBSITE_URL}}' => getenv('WEBSITE_URL') ?: 'https://ohmygudness.in',
        '{{LOGO_URL}}' => getenv('LOGO_URL') ?: ($baseUrl . '/backend/assets/logo.png'),
        '{{CURRENT_YEAR}}' => date('Y')
    ];
}

/**
 * MASTER DYNAMIC HTML EMAIL TEMPLATE RENDERER
 */
function renderEmailTemplate($templateType, $customPlaceholders = [])
{
    $defaults = getDefaultEmailPlaceholders();
    $placeholders = array_merge($defaults, $customPlaceholders);

    // Default Fallbacks
    if (!isset($placeholders['{{USER_NAME}}']) || empty($placeholders['{{USER_NAME}}'])) {
        $placeholders['{{USER_NAME}}'] = 'Valued Guest';
    }
    if (!isset($placeholders['{{OTP_CODE}}'])) {
        $placeholders['{{OTP_CODE}}'] = '000000';
    }

    $appName = $placeholders['{{APP_NAME}}'];
    $userName = $placeholders['{{USER_NAME}}'];
    $otpCode = $placeholders['{{OTP_CODE}}'];
    $supportEmail = $placeholders['{{SUPPORT_EMAIL}}'];
    $websiteUrl = $placeholders['{{WEBSITE_URL}}'];
    $logoUrl = $placeholders['{{LOGO_URL}}'];
    $currentYear = $placeholders['{{CURRENT_YEAR}}'];

    // Template Configurations
    if ($templateType === 'email_verification') {
        $subject = "Verify Your " . $appName . " Account";
        $preheader = "Your 6-digit email verification code is " . $otpCode;
        $heading = "Verify Your Email Address";
        $subHeading = "Welcome to " . htmlspecialchars($appName) . "! To complete your registration and activate your account, please enter the verification code below.";
        $showOtp = true;
        $validityText = "⏱️ Code valid for <strong>10 minutes</strong>";
        $securityNote = "For your protection, never share this verification code with anyone. Our concierge team will never ask for your code.";
        $ignoreNote = "If you did not create an account with us, you can safely ignore this email.";
        $ctaButton = null;

    } elseif ($templateType === 'forgot_password') {
        $subject = "Reset Your " . $appName . " Password";
        $preheader = "Your 6-digit password reset security code is " . $otpCode;
        $heading = "Password Reset Request";
        $subHeading = "We received a request to reset the password for your account. Please use the 6-digit security code below to set your new password.";
        $showOtp = true;
        $validityText = "⏱️ Code valid for <strong>10 minutes</strong>";
        $securityNote = "If you did not request a password reset, please ignore this message or contact support immediately if you suspect unauthorized activity.";
        $ignoreNote = "This code is single-use and will automatically expire after 10 minutes.";
        $ctaButton = null;

    } else { // welcome
        $subject = "Welcome to " . $appName . " | Luxury Floral & Experiences";
        $preheader = "Welcome to " . $appName . "! Your account has been verified.";
        $heading = "Welcome to " . htmlspecialchars($appName);
        $subHeading = "Your account has been successfully verified! We are thrilled to welcome you to our exclusive world of luxury floral arrangements, bespoke gift hampers, and unforgettable surprise experiences.";
        $showOtp = false;
        $validityText = "✨ Your account is active & fully verified";
        $securityNote = "You can now sign in to track live orders and save custom preferences";
        $ignoreNote = "Thank you for choosing " . htmlspecialchars($appName) . ".";
        $ctaButton = [
            'label' => 'Explore Collections',
            'url' => $websiteUrl . '/products'
        ];
    }

    $otpHtml = '';
    if ($showOtp) {
        $otpHtml = '
        <!-- OTP Card -->
        <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="margin: 24px 0;">
            <tr>
                <td align="center">
                    <div style="background: linear-gradient(135deg, #1E293B 0%, #0F172A 100%); border: 2px dashed #D4AF37; border-radius: 16px; padding: 24px; display: inline-block; width: 85%; max-width: 380px; box-shadow: inset 0 2px 8px rgba(0,0,0,0.5);">
                        <span style="font-family: \'Courier New\', Courier, monospace; font-size: 38px; font-weight: bold; color: #D4AF37; letter-spacing: 10px; display: block; text-shadow: 0 0 12px rgba(212, 175, 55, 0.4);">' . htmlspecialchars($otpCode) . '</span>
                    </div>
                </td>
            </tr>
        </table>';
    }

    $ctaHtml = '';
    if ($ctaButton) {
        $ctaHtml = '
        <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="margin: 28px 0 12px 0;">
            <tr>
                <td align="center">
                    <a href="' . htmlspecialchars($ctaButton['url']) . '" target="_blank" style="background: linear-gradient(135deg, #D4AF37 0%, #AA7C11 100%); color: #070D0A; font-family: \'Helvetica Neue\', Helvetica, Arial, sans-serif; font-size: 14px; font-weight: bold; text-decoration: none; padding: 14px 36px; border-radius: 12px; display: inline-block; letter-spacing: 1px; text-transform: uppercase; box-shadow: 0 4px 15px rgba(212, 175, 55, 0.3);">' . htmlspecialchars($ctaButton['label']) . '</a>
                </td>
            </tr>
        </table>';
    }

    $html = '
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta http-equiv="X-UA-Compatible" content="IE=edge">
        <title>' . htmlspecialchars($subject) . '</title>
        <style>
            body, table, td, a { -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
            table, td { mso-table-lspace: 0pt; mso-table-rspace: 0pt; }
            img { -ms-interpolation-mode: bicubic; border: 0; outline: none; text-decoration: none; }
            body { height: 100% !important; margin: 0 !important; padding: 0 !important; width: 100% !important; background-color: #090D16; color: #E2E8F0; }
            @media screen and (max-width: 600px) {
                .email-container { width: 100% !important; padding: 16px !important; }
                .content-padding { padding: 24px 18px !important; }
                .otp-code { font-size: 32px !important; letter-spacing: 6px !important; }
            }
        </style>
    </head>
    <body style="margin: 0; padding: 0; background-color: #090D16; font-family: \'Helvetica Neue\', Helvetica, Arial, sans-serif;">
        <!-- Hidden Preheader Text -->
        <div style="display: none; font-size: 1px; color: #090D16; line-height: 1px; max-height: 0px; max-width: 0px; opacity: 0; overflow: hidden;">
            ' . htmlspecialchars($preheader) . '
        </div>

        <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #090D16; table-layout: fixed;">
            <tr>
                <td align="center" style="padding: 40px 10px;">
                    <!-- Outer Card Wrapper -->
                    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" class="email-container" style="max-width: 560px; background-color: #0F172A; border: 1px solid #334155; border-radius: 24px; overflow: hidden; box-shadow: 0 20px 40px rgba(0,0,0,0.6);">
                        
                        <!-- Header Banner -->
                        <tr>
                            <td align="center" style="background: linear-gradient(135deg, #0F172A 0%, #1E293B 100%); padding: 32px 24px; border-bottom: 1px solid #334155;">
                                <a href="' . htmlspecialchars($websiteUrl) . '" target="_blank" style="text-decoration: none;">
                                    <img src="' . htmlspecialchars($logoUrl) . '" alt="' . htmlspecialchars($appName) . '" style="max-height: 52px; width: auto; display: block;" onerror="this.onerror=null; this.style.display=\'none\'; this.nextElementSibling.style.display=\'block\';">
                                    <div style="display: none; font-family: \'Georgia\', serif; font-size: 24px; font-weight: bold; color: #D4AF37; letter-spacing: 3px; text-transform: uppercase;">' . htmlspecialchars($appName) . '</div>
                                </a>
                            </td>
                        </tr>

                        <!-- Body Content -->
                        <tr>
                            <td class="content-padding" style="padding: 36px 32px; text-align: center; background-color: #0F172A;">
                                <p style="font-size: 13px; font-weight: 600; color: #D4AF37; text-transform: uppercase; letter-spacing: 2px; margin: 0 0 12px 0;">' . htmlspecialchars($appName) . ' Security</p>
                                
                                <h1 style="font-family: \'Georgia\', serif; font-size: 24px; font-weight: bold; color: #F8FAFC; margin: 0 0 12px 0; line-height: 1.3;">' . htmlspecialchars($heading) . '</h1>
                                
                                <p style="font-size: 14px; color: #CBD5E1; margin: 0 0 20px 0; line-height: 1.6;">Hello <strong style="color: #F8FAFC;">' . htmlspecialchars($userName) . '</strong>,</p>
                                
                                <p style="font-size: 13px; color: #94A3B8; margin: 0 0 24px 0; line-height: 1.6;">' . htmlspecialchars($subHeading) . '</p>

                                ' . $otpHtml . '
                                ' . $ctaHtml . '

                                <!-- Validity Badge -->
                                <div style="margin: 20px 0; display: inline-block; background-color: rgba(212, 175, 55, 0.1); border: 1px solid rgba(212, 175, 55, 0.3); border-radius: 12px; padding: 10px 18px; font-size: 12px; color: #F1F5F9;">
                                    ' . $validityText . '
                                </div>

                                <!-- Security Notice Box -->
                                <div style="background-color: #1E293B; border-left: 3px solid #D4AF37; border-radius: 8px; padding: 14px 16px; margin: 20px 0 10px 0; text-align: left;">
                                    <p style="font-size: 12px; color: #CBD5E1; margin: 0; line-height: 1.5;">🔒 <strong>Security Note:</strong> ' . htmlspecialchars($securityNote) . '</p>
                                </div>

                                <p style="font-size: 11px; color: #64748B; margin: 16px 0 0 0; line-height: 1.5;">' . htmlspecialchars($ignoreNote) . '</p>
                            </td>
                        </tr>

                        <!-- Professional Footer -->
                        <tr>
                            <td align="center" style="background-color: #090D16; padding: 24px 20px; border-top: 1px solid #1E293B; text-align: center;">
                                <p style="font-size: 12px; font-weight: bold; color: #D4AF37; margin: 0 0 6px 0; letter-spacing: 1px;">' . htmlspecialchars($appName) . '</p>
                                <p style="font-size: 11px; color: #64748B; margin: 0 0 12px 0;">Luxury Floral Arrangements & Bespoke Surprises</p>
                                
                                <p style="font-size: 11px; color: #94A3B8; margin: 0 0 14px 0;">
                                    Need assistance? Contact our team at 
                                    <a href="mailto:' . htmlspecialchars($supportEmail) . '" style="color: #D4AF37; text-decoration: none; font-weight: 500;">' . htmlspecialchars($supportEmail) . '</a>
                                </p>

                                <p style="font-size: 11px; color: #64748B; margin: 0 0 16px 0;">
                                    <a href="' . htmlspecialchars($websiteUrl) . '" target="_blank" style="color: #64748B; text-decoration: none;">Website</a> &bull; 
                                    <a href="' . htmlspecialchars($websiteUrl) . '/privacy" target="_blank" style="color: #64748B; text-decoration: none;">Privacy Policy</a> &bull; 
                                    <a href="' . htmlspecialchars($websiteUrl) . '/terms" target="_blank" style="color: #64748B; text-decoration: none;">Terms of Service</a>
                                </p>

                                <p style="font-size: 10px; color: #475569; margin: 0;">
                                    &copy; ' . htmlspecialchars($currentYear) . ' ' . htmlspecialchars($appName) . '. All rights reserved.
                                </p>
                            </td>
                        </tr>

                    </table>
                </td>
            </tr>
        </table>
    </body>
    </html>';

    return $html;
}

/**
 * Convenience Helper Functions
 */
function buildEmailVerificationTemplate($userName, $otpCode)
{
    return renderEmailTemplate('email_verification', [
        '{{USER_NAME}}' => $userName,
        '{{OTP_CODE}}' => $otpCode
    ]);
}

function buildForgotPasswordTemplate($userName, $otpCode)
{
    return renderEmailTemplate('forgot_password', [
        '{{USER_NAME}}' => $userName,
        '{{OTP_CODE}}' => $otpCode
    ]);
}

function buildWelcomeEmailTemplate($userName)
{
    return renderEmailTemplate('welcome', [
        '{{USER_NAME}}' => $userName
    ]);
}

/**
 * Builds HTML Order Confirmation Email for the Customer
 */
function buildOrderConfirmationEmail($order, $items = [])
{
    $appName = 'Oh My Gudness';
    $websiteUrl = 'https://ohmygudness.in';
    $supportEmail = 'info@ohmygudness.in';
    $supportPhone = '+91 8147736396';
    $orderId = htmlspecialchars($order['id'] ?? 'N/A');
    $customerName = htmlspecialchars($order['customer_name'] ?? 'Valued Client');
    $totalAmount = number_format((float)($order['total_amount'] ?? 0), 2);
    $deliveryAddress = htmlspecialchars($order['delivery_address'] ?? 'Bangalore Delivery');
    $deliveryDate = !empty($order['delivery_date']) ? date('D, d M Y', strtotime($order['delivery_date'])) : 'Express Same-Day';
    $deliveryTime = htmlspecialchars($order['delivery_time'] ?? 'Standard Slot');
    $paymentMethod = strtoupper(htmlspecialchars($order['payment_method'] ?? 'Online Payment'));

    $itemsRows = '';
    foreach ($items as $item) {
        $pName = htmlspecialchars($item['name'] ?? ($item['product_name'] ?? 'Luxury Arrangement'));
        $qty = (int)($item['quantity'] ?? 1);
        $unitPrice = (float)($item['unit_price'] ?? ($item['price'] ?? 0));
        $itemTotal = number_format($unitPrice * $qty, 2);

        $itemsRows .= '
        <tr style="border-bottom: 1px solid #1E293B;">
            <td style="padding: 12px 6px; text-align: left; font-size: 13px; color: #F8FAFC;">' . $pName . '</td>
            <td style="padding: 12px 6px; text-align: center; font-size: 13px; color: #CBD5E1;">' . $qty . '</td>
            <td style="padding: 12px 6px; text-align: right; font-size: 13px; color: #D4AF37; font-weight: 600;">₹' . $itemTotal . '</td>
        </tr>';
    }

    $html = '<!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Order Confirmed #' . $orderId . '</title>
    </head>
    <body style="margin: 0; padding: 0; background-color: #090D16; font-family: \'Helvetica Neue\', Helvetica, Arial, sans-serif;">
        <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #090D16;">
            <tr>
                <td align="center" style="padding: 30px 10px;">
                    <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width: 580px; background-color: #0F172A; border: 1px solid #334155; border-radius: 20px; overflow: hidden; box-shadow: 0 16px 36px rgba(0,0,0,0.5);">
                        <tr>
                            <td align="center" style="background: linear-gradient(135deg, #0F172A 0%, #1E293B 100%); padding: 28px; border-bottom: 1px solid #334155;">
                                <div style="font-family: \'Georgia\', serif; font-size: 22px; font-weight: bold; color: #D4AF37; letter-spacing: 3px; text-transform: uppercase;">OH MY GUDNESS</div>
                                <div style="font-size: 11px; color: #94A3B8; letter-spacing: 1px; margin-top: 4px; text-transform: uppercase;">Luxury Floristry &amp; Surprise House &bull; Bangalore</div>
                            </td>
                        </tr>
                        <tr>
                            <td style="padding: 32px 28px; background-color: #0F172A;">
                                <div style="display: inline-block; background-color: rgba(34, 197, 94, 0.15); border: 1px solid rgba(34, 197, 94, 0.4); border-radius: 999px; padding: 6px 14px; font-size: 12px; color: #4ADE80; font-weight: 600; margin-bottom: 16px;">
                                    ✓ Order Successfully Placed &amp; Confirmed
                                </div>
                                <h1 style="font-family: \'Georgia\', serif; font-size: 24px; color: #F8FAFC; margin: 0 0 10px 0;">Thank You for Your Order!</h1>
                                <p style="font-size: 14px; color: #CBD5E1; line-height: 1.6; margin: 0 0 20px 0;">
                                    Dear <strong style="color: #F8FAFC;">' . $customerName . '</strong>,<br>
                                    Your order has been received and forwarded to our floral atelier. Our master florists are curating your fresh stems with utmost precision.
                                </p>

                                <div style="background-color: #1E293B; border-radius: 12px; padding: 16px 20px; margin-bottom: 24px; border: 1px solid #334155;">
                                    <div style="font-size: 12px; color: #94A3B8; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 4px;">Order Identification</div>
                                    <div style="font-size: 16px; font-weight: bold; color: #D4AF37; font-family: monospace;">#' . $orderId . '</div>
                                </div>

                                <h2 style="font-family: \'Georgia\', serif; font-size: 16px; color: #F8FAFC; margin: 0 0 12px 0; border-bottom: 1px solid #334155; padding-bottom: 6px;">Order Summary</h2>
                                <table role="presentation" border="0" cellpadding="0" cellspacing="0" width="100%" style="margin-bottom: 20px;">
                                    <thead>
                                        <tr style="border-bottom: 2px solid #334155;">
                                            <th style="padding: 8px 6px; text-align: left; font-size: 11px; color: #94A3B8; text-transform: uppercase;">Item</th>
                                            <th style="padding: 8px 6px; text-align: center; font-size: 11px; color: #94A3B8; text-transform: uppercase;">Qty</th>
                                            <th style="padding: 8px 6px; text-align: right; font-size: 11px; color: #94A3B8; text-transform: uppercase;">Price</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        ' . $itemsRows . '
                                    </tbody>
                                    <tfoot>
                                        <tr>
                                            <td colspan="2" style="padding: 14px 6px; text-align: right; font-size: 14px; font-weight: bold; color: #F8FAFC;">Total Amount Paid:</td>
                                            <td style="padding: 14px 6px; text-align: right; font-size: 18px; font-weight: bold; color: #D4AF37;">₹' . $totalAmount . '</td>
                                        </tr>
                                    </tfoot>
                                </table>

                                <h2 style="font-family: \'Georgia\', serif; font-size: 16px; color: #F8FAFC; margin: 24px 0 12px 0; border-bottom: 1px solid #334155; padding-bottom: 6px;">Delivery Details</h2>
                                <div style="background-color: #1E293B; border-radius: 12px; padding: 16px 20px; font-size: 13px; line-height: 1.6; color: #CBD5E1;">
                                    <div style="margin-bottom: 8px;">📍 <strong>Delivery Address:</strong> ' . $deliveryAddress . '</div>
                                    <div style="margin-bottom: 8px;">📅 <strong>Delivery Date:</strong> ' . $deliveryDate . '</div>
                                    <div style="margin-bottom: 8px;">⏰ <strong>Time Slot:</strong> ' . $deliveryTime . '</div>
                                    <div>💳 <strong>Payment Method:</strong> ' . $paymentMethod . ' (Paid)</div>
                                </div>

                                <div style="text-align: center; margin: 32px 0 12px 0;">
                                    <a href="' . $websiteUrl . '/#/orders" style="display: inline-block; background: linear-gradient(135deg, #F5C518 0%, #D4AF37 100%); color: #0F172A; text-decoration: none; padding: 14px 28px; border-radius: 999px; font-weight: bold; font-size: 14px; box-shadow: 0 4px 16px rgba(212, 175, 55, 0.4);">
                                        View Live Order Status &rarr;
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <tr>
                            <td align="center" style="background-color: #090D16; padding: 20px; border-top: 1px solid #1E293B; font-size: 11px; color: #64748B;">
                                <p style="margin: 0 0 6px 0;">Need concierge assistance? Call/WhatsApp: <a href="tel:' . $supportPhone . '" style="color: #D4AF37; text-decoration: none;">' . $supportPhone . '</a> or email <a href="mailto:' . $supportEmail . '" style="color: #D4AF37; text-decoration: none;">' . $supportEmail . '</a></p>
                                <p style="margin: 0;">&copy; ' . date('Y') . ' Oh My Gudness. All rights reserved.</p>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </body>
    </html>';

    return $html;
}

/**
 * Builds HTML Order Notification Email for the Store Admin
 */
function buildAdminOrderNotificationEmail($order, $items = [])
{
    $orderId = htmlspecialchars($order['id'] ?? 'N/A');
    $customerName = htmlspecialchars($order['customer_name'] ?? 'N/A');
    $customerEmail = htmlspecialchars($order['customer_email'] ?? 'N/A');
    $customerPhone = htmlspecialchars($order['customer_phone'] ?? 'N/A');
    $totalAmount = number_format((float)($order['total_amount'] ?? 0), 2);
    $deliveryAddress = htmlspecialchars($order['delivery_address'] ?? 'N/A');
    $deliveryDate = !empty($order['delivery_date']) ? date('D, d M Y', strtotime($order['delivery_date'])) : 'N/A';
    $deliveryTime = htmlspecialchars($order['delivery_time'] ?? 'N/A');
    $orderTime = !empty($order['created_at']) ? $order['created_at'] : date('Y-m-d H:i:s');

    $itemsList = '';
    foreach ($items as $item) {
        $pName = htmlspecialchars($item['name'] ?? ($item['product_name'] ?? 'Item'));
        $qty = (int)($item['quantity'] ?? 1);
        $unitPrice = (float)($item['unit_price'] ?? ($item['price'] ?? 0));
        $price = number_format($unitPrice, 2);
        $itemsList .= '<li style="margin-bottom: 6px;"><strong>' . $pName . '</strong> &times; ' . $qty . ' (₹' . $price . ' each)</li>';
    }

    $html = '
    <div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; background: #ffffff; padding: 24px; border: 1px solid #e2e8f0; border-radius: 12px;">
        <div style="background: #1e293b; color: #f8fafc; padding: 16px; border-radius: 8px; margin-bottom: 20px;">
            <h2 style="margin: 0 0 6px 0; color: #f59e0b; font-size: 20px;">🚨 [NEW PAID ORDER RECEIVED]</h2>
            <div style="font-size: 14px;">Order #' . $orderId . ' &bull; <strong>₹' . $totalAmount . '</strong></div>
        </div>

        <h3 style="color: #0f172a; border-bottom: 2px solid #f1f5f9; padding-bottom: 6px;">Customer Information</h3>
        <p style="font-size: 14px; line-height: 1.6; color: #334155;">
            <strong>Customer:</strong> ' . $customerName . '<br>
            <strong>Phone:</strong> <a href="tel:' . $customerPhone . '">' . $customerPhone . '</a> &bull; <a href="https://wa.me/91' . preg_replace('/[^0-9]/', '', $customerPhone) . '">Chat on WhatsApp</a><br>
            <strong>Email:</strong> <a href="mailto:' . $customerEmail . '">' . $customerEmail . '</a><br>
            <strong>Order Placed At:</strong> ' . $orderTime . '
        </p>

        <h3 style="color: #0f172a; border-bottom: 2px solid #f1f5f9; padding-bottom: 6px;">Delivery Details</h3>
        <p style="font-size: 14px; line-height: 1.6; color: #334155;">
            <strong>Delivery Date:</strong> <span style="color: #b45309; font-weight: bold;">' . $deliveryDate . '</span><br>
            <strong>Time Slot:</strong> <span style="color: #b45309; font-weight: bold;">' . $deliveryTime . '</span><br>
            <strong>Address:</strong> ' . $deliveryAddress . '
        </p>

        <h3 style="color: #0f172a; border-bottom: 2px solid #f1f5f9; padding-bottom: 6px;">Items to Prepare</h3>
        <ul style="font-size: 14px; color: #334155; line-height: 1.6;">
            ' . $itemsList . '
        </ul>

        <div style="margin-top: 24px; padding-top: 16px; border-top: 1px solid #e2e8f0; text-align: center;">
            <a href="https://ohmygudness.in/backend/admin_orders.php" style="background: #0f172a; color: #ffffff; text-decoration: none; padding: 10px 20px; border-radius: 6px; font-size: 14px; font-weight: bold;">
                Open in Admin Orders &rarr;
            </a>
        </div>
    </div>';

    return $html;
}

/**
 * Builds HTML Bespoke Inquiry Alert Email for Store Admin
 */
function buildAdminInquiryAlertEmail($inquiry)
{
    $name = htmlspecialchars($inquiry['name'] ?? 'Valued Customer');
    $email = htmlspecialchars($inquiry['email'] ?? 'N/A');
    $phone = htmlspecialchars($inquiry['contact_no'] ?? ($inquiry['contactNo'] ?? 'N/A'));
    $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
    if (strlen($cleanPhone) === 10) {
        $cleanPhone = '91' . $cleanPhone;
    }
    
    $eventType = htmlspecialchars($inquiry['event_type'] ?? ($inquiry['eventType'] ?? 'Bespoke Experience'));
    $package = htmlspecialchars($inquiry['package_name'] ?? ($inquiry['selectedPackage'] ?? $eventType));
    $upgrades = htmlspecialchars($inquiry['upgrades'] ?? ($inquiry['service_name'] ?? ($inquiry['serviceName'] ?? 'Standard Package')));
    $address = htmlspecialchars($inquiry['address'] ?? '');
    $city = htmlspecialchars($inquiry['city'] ?? 'Bengaluru');
    $pincode = htmlspecialchars($inquiry['pincode'] ?? '');
    $location = trim($address . ($pincode ? " (PIN: {$pincode})" : "") . ($city ? ", {$city}" : ""));
    $message = nl2br(htmlspecialchars($inquiry['message'] ?? ''));
    $time = !empty($inquiry['created_at']) ? $inquiry['created_at'] : date('D, d M Y - h:i A');

    $html = '
    <div style="font-family: \'Helvetica Neue\', Arial, sans-serif; max-width: 620px; margin: 0 auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; overflow: hidden; box-shadow: 0 4px 12px rgba(0,0,0,0.05);">
        <!-- Luxury Dark / Amber Header -->
        <div style="background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); padding: 26px 28px; text-align: left; border-bottom: 3px solid #d97706;">
            <div style="color: #f59e0b; font-size: 11px; font-weight: bold; letter-spacing: 2px; text-transform: uppercase; margin-bottom: 6px;">✨ NEW BESPOKE EXPERIENCE INQUIRY</div>
            <h1 style="color: #ffffff; font-size: 22px; margin: 0; font-family: Georgia, serif; font-weight: normal;">' . $eventType . '</h1>
            <div style="color: #94a3b8; font-size: 12px; margin-top: 6px;">Received: ' . $time . '</div>
        </div>

        <div style="padding: 28px;">
            <!-- Client Quick Contact Box -->
            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; margin-bottom: 24px;">
                <div style="font-size: 11px; font-weight: bold; color: #64748b; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 8px;">Client Details</div>
                <div style="font-size: 18px; font-weight: bold; color: #0f172a; margin-bottom: 6px;">' . $name . '</div>
                <div style="font-size: 14px; color: #334155; margin-bottom: 14px;">
                    <strong>Email:</strong> <a href="mailto:' . $email . '" style="color: #2563eb; text-decoration: none;">' . $email . '</a>
                </div>

                <!-- Instant Action Buttons -->
                <div style="margin-top: 10px;">
                    <a href="https://wa.me/' . $cleanPhone . '" style="display: inline-block; background: #25D366; color: #ffffff; text-decoration: none; padding: 10px 18px; border-radius: 8px; font-size: 13px; font-weight: bold; margin-right: 8px; margin-bottom: 8px;">
                        💬 Chat on WhatsApp (' . $phone . ')
                    </a>
                    <a href="tel:' . $phone . '" style="display: inline-block; background: #0f172a; color: #ffffff; text-decoration: none; padding: 10px 18px; border-radius: 8px; font-size: 13px; font-weight: bold;">
                        📞 Direct Call
                    </a>
                </div>
            </div>

            <!-- Experience Specifications -->
            <h3 style="color: #0f172a; font-size: 15px; margin: 0 0 12px 0; border-bottom: 2px solid #f1f5f9; padding-bottom: 6px;">Experience & Package Specifications</h3>
            <table style="width: 100%; border-collapse: collapse; font-size: 14px; margin-bottom: 24px;">
                <tr>
                    <td style="padding: 8px 0; color: #64748b; width: 140px; vertical-align: top;"><strong>Experience:</strong></td>
                    <td style="padding: 8px 0; color: #0f172a; font-weight: 600;">' . $package . '</td>
                </tr>
                <tr>
                    <td style="padding: 8px 0; color: #64748b; vertical-align: top;"><strong>Upgrades / Addons:</strong></td>
                    <td style="padding: 8px 0; color: #b45309; font-weight: 600;">' . ($upgrades ?: 'None specified') . '</td>
                </tr>
                <tr>
                    <td style="padding: 8px 0; color: #64748b; vertical-align: top;"><strong>Venue / Location:</strong></td>
                    <td style="padding: 8px 0; color: #0f172a;">' . ($location ?: 'Bengaluru (To be decided)') . '</td>
                </tr>
            </table>

            <!-- Client Brief / Message -->
            <h3 style="color: #0f172a; font-size: 15px; margin: 0 0 10px 0; border-bottom: 2px solid #f1f5f9; padding-bottom: 6px;">Client Brief & Special Requirements</h3>
            <div style="background: #fffbeb; border: 1px solid #fef3c7; border-left: 4px solid #f59e0b; padding: 16px; border-radius: 8px; font-size: 14px; line-height: 1.6; color: #78350f; margin-bottom: 26px;">
                ' . ($message ?: 'No additional notes provided.') . '
            </div>

            <!-- Admin Link Button -->
            <div style="text-align: center; padding-top: 10px; border-top: 1px solid #e2e8f0;">
                <a href="https://ohmygudness.in/backend/admin_inquiries.php" style="display: inline-block; background: linear-gradient(135deg, #d97706 0%, #b45309 100%); color: #ffffff; text-decoration: none; padding: 12px 28px; border-radius: 50px; font-size: 14px; font-weight: bold; letter-spacing: 0.5px; box-shadow: 0 2px 8px rgba(217, 119, 6, 0.25);">
                    Open in Admin Inquiries Portal &rarr;
                </a>
            </div>
        </div>

        <div style="background: #f8fafc; padding: 14px; text-align: center; font-size: 12px; color: #94a3b8; border-top: 1px solid #e2e8f0;">
            Oh My Gudness Bangalore &bull; Bespoke Floristry & Surprise Planning
        </div>
    </div>';

    return $html;
}

/**
 * Builds HTML Acknowledgment Email for Customer
 */
function buildCustomerInquiryConfirmationEmail($inquiry)
{
    $name = htmlspecialchars($inquiry['name'] ?? 'Valued Customer');
    $eventType = htmlspecialchars($inquiry['event_type'] ?? ($inquiry['eventType'] ?? 'Bespoke Experience'));
    $package = htmlspecialchars($inquiry['package_name'] ?? ($inquiry['selectedPackage'] ?? $eventType));
    $upgrades = htmlspecialchars($inquiry['upgrades'] ?? ($inquiry['service_name'] ?? ($inquiry['serviceName'] ?? '')));

    $html = '
    <div style="font-family: \'Helvetica Neue\', Arial, sans-serif; max-width: 600px; margin: 0 auto; background: #ffffff; border: 1px solid #f1f5f9; border-radius: 16px; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.06);">
        <!-- Luxury Brand Header -->
        <div style="background: #0a0e17; padding: 32px 24px; text-align: center; border-bottom: 2px solid #d4af37;">
            <div style="color: #d4af37; font-size: 20px; font-weight: 700; letter-spacing: 4px; font-family: Georgia, serif; text-transform: uppercase;">
                OH MY GUDNESS
            </div>
            <div style="color: #94a3b8; font-size: 11px; letter-spacing: 2px; text-transform: uppercase; margin-top: 6px;">
                Bespoke Floristry & Luxury Celebrations &bull; Bangalore
            </div>
        </div>

        <div style="padding: 32px 28px;">
            <h2 style="color: #0f172a; font-size: 22px; font-family: Georgia, serif; margin: 0 0 14px 0; font-weight: normal;">
                Dear ' . $name . ',
            </h2>

            <p style="color: #334155; font-size: 15px; line-height: 1.7; margin: 0 0 20px 0;">
                Thank you for inquiring with <strong>Oh My Gudness</strong>. We have received your inquiry for the <strong>' . $package . '</strong> bespoke experience.
            </p>

            <div style="background: #fdfbf7; border: 1px solid #f3ebd8; border-radius: 12px; padding: 20px; margin: 24px 0;">
                <div style="font-size: 11px; font-weight: bold; color: #b45309; text-transform: uppercase; letter-spacing: 1.5px; margin-bottom: 10px;">
                    ✨ Your Experience Summary
                </div>
                <div style="font-size: 14px; color: #1e293b; line-height: 1.6;">
                    <strong>Experience:</strong> ' . $package . '<br>
                    ' . ($upgrades ? '<strong>Selected Additions:</strong> ' . $upgrades . '<br>' : '') . '
                    <strong>Status:</strong> Assigned to Lead Surprise Architect
                </div>
            </div>

            <!-- Promise Box -->
            <div style="background: #ecfdf5; border-left: 4px solid #10b981; padding: 16px 20px; border-radius: 8px; margin: 24px 0;">
                <h4 style="margin: 0 0 6px 0; color: #065f46; font-size: 14px;">⏱️ Guaranteed 2-Hour Specialist Response</h4>
                <p style="margin: 0; font-size: 13px; color: #047857; line-height: 1.5;">
                    Our lead surprise architect will personally contact you within 2 hours to confirm date availability, share customized decor inspirations, and curate your celebration down to the finest detail.
                </p>
            </div>

            <p style="color: #475569; font-size: 14px; line-height: 1.6;">
                Need urgent assistance or have immediate questions? Reach our concierge directly:
            </p>

            <div style="margin: 20px 0 28px 0; text-align: center;">
                <a href="https://wa.me/918147736396" style="display: inline-block; background: #25D366; color: #ffffff; text-decoration: none; padding: 12px 26px; border-radius: 50px; font-size: 14px; font-weight: bold; box-shadow: 0 4px 12px rgba(37, 211, 102, 0.25);">
                    💬 Connect with Concierge on WhatsApp
                </a>
            </div>

            <div style="border-top: 1px solid #f1f5f9; padding-top: 20px; font-size: 13px; color: #64748b; line-height: 1.6;">
                Warm regards,<br>
                <strong style="color: #0f172a;">The Concierge Team</strong><br>
                Oh My Gudness &bull; Banashankari 2nd Stage, Bengaluru<br>
                <a href="tel:+918147736396" style="color: #64748b; text-decoration: none;">+91 81477 36396</a> &bull; <a href="mailto:info@ohmygudness.in" style="color: #64748b; text-decoration: none;">info@ohmygudness.in</a>
            </div>
        </div>
    </div>';

    return $html;
}

/**
 * Dispatches both Admin Notification and Customer Acknowledgment Emails for Inquiries
 */
function dispatchInquiryEmails($inquiry)
{
    // 1. Send Alert to Store Admin(s)
    $adminSubject = "✨ [NEW INQUIRY] " . ($inquiry['event_type'] ?? 'Surprise Event') . " from " . ($inquiry['name'] ?? 'Client');
    $adminHtml = buildAdminInquiryAlertEmail($inquiry);
    foreach (getAdminNotificationEmails() as $adminEmail) {
        sendEmail($adminEmail, $adminSubject, $adminHtml);
    }

    // 2. Send Acknowledgment to Customer
    $customerEmail = trim($inquiry['email'] ?? '');
    if (!empty($customerEmail) && filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
        $customerSubject = "✨ Your Bespoke Experience Inquiry with Oh My Gudness Bangalore";
        $customerHtml = buildCustomerInquiryConfirmationEmail($inquiry);
        sendEmail($customerEmail, $customerSubject, $customerHtml);
    }

    return true;
}

/**
 * Dispatches Admin Notification and Customer Acknowledgment Emails for Custom Floral Requests
 */
function dispatchCustomisationEmails($customisation)
{
    $name = htmlspecialchars($customisation['name'] ?? 'Valued Customer');
    $email = htmlspecialchars($customisation['email'] ?? 'N/A');
    $phone = htmlspecialchars($customisation['contact_no'] ?? 'N/A');
    $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
    if (strlen($cleanPhone) === 10) {
        $cleanPhone = '91' . $cleanPhone;
    }
    $eventType = htmlspecialchars($customisation['event_type'] ?? 'Custom Floral Arrangement');
    $serviceName = htmlspecialchars($customisation['service_name'] ?? '');
    $address = htmlspecialchars($customisation['address'] ?? 'N/A');
    $city = htmlspecialchars($customisation['city'] ?? 'Bengaluru');
    $message = nl2br(htmlspecialchars($customisation['message'] ?? ''));
    $time = !empty($customisation['created_at']) ? $customisation['created_at'] : date('D, d M Y - h:i A');

    $adminSubject = "🌸 [NEW CUSTOMISATION] " . ($customisation['event_type'] ?? 'Custom Floral') . " from " . ($customisation['name'] ?? 'Client');
    $adminHtml = '
    <div style="font-family: Arial, sans-serif; max-width: 620px; margin: 0 auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; overflow: hidden;">
        <div style="background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); padding: 24px 28px; border-bottom: 3px solid #d97706;">
            <div style="color: #f59e0b; font-size: 11px; font-weight: bold; letter-spacing: 2px; text-transform: uppercase; margin-bottom: 6px;">🌸 NEW CUSTOM FLORAL REQUEST</div>
            <h1 style="color: #ffffff; font-size: 20px; margin: 0; font-family: Georgia, serif;">' . $eventType . '</h1>
            <div style="color: #94a3b8; font-size: 12px; margin-top: 6px;">Received: ' . $time . '</div>
        </div>
        <div style="padding: 24px 28px;">
            <p style="font-size: 14px; color: #334155; line-height: 1.6; margin-top: 0;">
                <strong>Customer:</strong> ' . $name . '<br>
                <strong>Phone:</strong> <a href="tel:' . $phone . '">' . $phone . '</a> &bull; <a href="https://wa.me/' . $cleanPhone . '">Chat on WhatsApp</a><br>
                <strong>Email:</strong> <a href="mailto:' . $email . '">' . $email . '</a><br>
                ' . ($serviceName ? '<strong>Selection:</strong> ' . $serviceName . '<br>' : '') . '
                <strong>Location:</strong> ' . $address . ($city ? ', ' . $city : '') . '
            </p>
            <div style="background: #fffbeb; border-left: 4px solid #f59e0b; padding: 14px 16px; border-radius: 8px; font-size: 14px; color: #78350f; margin: 18px 0;">
                ' . ($message ?: 'No message provided.') . '
            </div>
            <div style="text-align: center; margin-top: 22px;">
                <a href="https://ohmygudness.in/backend/admin.php?tab=customisations" style="display: inline-block; background: #0f172a; color: #ffffff; text-decoration: none; padding: 10px 22px; border-radius: 8px; font-size: 13px; font-weight: bold;">
                    Open in Admin Customisations &rarr;
                </a>
            </div>
        </div>
    </div>';

    foreach (getAdminNotificationEmails() as $adminEmail) {
        sendEmail($adminEmail, $adminSubject, $adminHtml);
    }

    $customerEmail = trim($customisation['email'] ?? '');
    if (!empty($customerEmail) && filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
        $customerSubject = "🌸 We Received Your Custom Floral Request | Oh My Gudness";
        $customerHtml = '
        <div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; overflow: hidden;">
            <div style="background: #0a0e17; padding: 28px 24px; text-align: center; border-bottom: 2px solid #d4af37;">
                <div style="color: #d4af37; font-size: 20px; font-weight: 700; letter-spacing: 4px; font-family: Georgia, serif;">OH MY GUDNESS</div>
            </div>
            <div style="padding: 28px;">
                <h2 style="margin-top: 0; font-family: Georgia, serif; color: #0f172a;">Dear ' . $name . ',</h2>
                <p style="font-size: 14px; color: #334155; line-height: 1.7;">
                    Thank you for sharing your custom floral vision with <strong>Oh My Gudness</strong>! Our master florist team has received your request for <strong>' . $eventType . '</strong> and will contact you shortly.
                </p>
                <p style="font-size: 13px; color: #64748b; margin-top: 24px;">
                    Need quick help? WhatsApp us at <a href="https://wa.me/918147736396" style="color: #16a34a;">+91 81477 36396</a> or reply to <a href="mailto:info@ohmygudness.in">info@ohmygudness.in</a>.
                </p>
            </div>
        </div>';
        sendEmail($customerEmail, $customerSubject, $customerHtml);
    }

    return true;
}
