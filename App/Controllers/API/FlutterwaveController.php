<?php

namespace App\Controllers\API;

use App\Core\DB;
use PDO;
use Dotenv\Dotenv;
use Resend;
use PDOException;

use PHPMailer\PHPMailer\PHPMailer;
use Exception;

class FlutterwaveController{

    protected $pdo;
    protected $secretKey;
    protected $userId;
    protected $enomUserId;
    protected $enomApiToken;
    protected $whmUsername;
    protected $whmApiToken;
    protected $whmHostname;
    protected $encryptionKey;
    protected $encryptionIV;
    protected $resend;
    protected $resendApiCode;
    protected $server;
    protected $whogohostUsername;
    protected $whogohostApi;
    protected $mailcowApi;
    protected $mailCowUrl;
    protected $dynadotApiKey;
    protected $dynadotApiSecret;
    protected $referralPercentage;
    protected $bonus;

    protected $smtpPassword;
    protected $smtpUsername;
    protected $smtpHost;
    protected $smtpPort;
    protected $smtpEncryption;

    public function __construct(){

        $dotenv = Dotenv::createImmutable(__DIR__ . '/../../../');
        $dotenv->load();

        $this->pdo = DB::connection();
        $this->secretKey = $_ENV['FLUTTERWAVE_SECRETE_KEY'] ?? null;
        $this->mailcowApi = $_ENV['MAIL_COW_READ_WRITE_API'] ?? null;
        $this->mailCowUrl = 'https://mail.iruhost.com';
        $this->userId = $_SESSION['user']['user_id'] ?? null;
        $this->enomUserId = $_ENV['ENOM_USER_ID'];
        $this->enomApiToken = $_ENV['ENOM_USER_API_TOKEN'] ?? null;
        $this->whmUsername = $_ENV['WHM_USERNAME'] ?? null;
        $this->whmApiToken = $_ENV['WHM_API_TOKEN'] ?? null;
        $this->whmHostname = $_ENV['WHM_HOST'] ?? null;
        $this->encryptionKey = hash('sha256', $_ENV['ENCRYPTION_KEY']);
        $this->encryptionIV = substr(hash('sha256', $_ENV['ENCRYPTION_IV']), 0, 16);
        $this->resendApiCode = $_ENV['RESEND_API_KEY'] ?? null;

        $this->smtpHost = $_ENV['SMTP_HOST'] ?? null;
        $this->smtpPort = $_ENV['SMTP_PORT'] ?? null;
        $this->smtpUsername = $_ENV['SMTP_USERNAME'] ?? null;
        $this->smtpPassword = $_ENV['SMTP_PASSWORD'] ?? null;
        $this->smtpEncryption = $_ENV['SMTP_ENCRYPTION'] ?? null;
        //$this->resend = Resend::client($this->resendApiCode);
        $this->server = $_ENV['IP'] ?? null;
        $this->whogohostUsername = $_ENV['WHOGOHOST_USERNAME'] ?? null;
        $this->whogohostApi = $_ENV['WHOGOHOST_API'] ?? null;
        $this->dynadotApiKey = $_ENV['DYNADOT_API_PRODUCTION_KEY'] ?? null;
        $this->dynadotApiSecret = $_ENV['DYNADOT_SECRETE_KEY'] ?? null;
        $this->referralPercentage = 0.25;
        $this->bonus = 0;
    }

    public function PaymentSuccessful(){
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode([
                'status' => 'error',
                'message' => 'Invalid request method'
            ]);
            return;
        }

        $data = json_decode(file_get_contents("php://input"), true);

        $stmt = $this->pdo->prepare("SELECT * FROM cart WHERE user_id = ?");
        $stmt->execute([$this->userId]);

        if ($stmt->rowCount() < 1) {
            echo json_encode([
                'status' => 'empty',
                'message' => 'No item in cart'
            ]);
            return;
        }

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $totalPrice = 0;
        $content = '';

        /*
        |--------------------------------------------------------------------------
        | Initialize statuses
        |--------------------------------------------------------------------------
        */

        $domain_status = 'not processed';
        $hosting_status = 'not processed';
        $ssl_status = 'not processed';
        $email_status = 'not processed';
        $web_status = 'not processed';

        $domain_message = 'not processed';
        $hosting_message = 'not processed';
        $ssl_message = 'not processed';
        $email_message = 'not processed';
        $web_message = 'not processed';

        /*
        |--------------------------------------------------------------------------
        | Initialize bonuses
        |--------------------------------------------------------------------------
        */

        //https://www.iruhost.com/checkout?status=completed&tx_ref=ref_6ac442a688190&transaction_id=2101506440

        $domain_bonus = 0;
        $hosting_bonus = 0;
        $ng_bonus = 0;
        $ssl_bonus = 0;
        $email_bonus = 0;
        $web_bonus = 0;

        $domainBonus = 0;
        $hostingBonus = 0;
        $ngBonus = 0;
        $sslBonus = 0;
        $emailBonus = 0;
        $webBonus = 0;

        /*
        |--------------------------------------------------------------------------
        | Initialize referral names
        |--------------------------------------------------------------------------
        */

        $recordDomainName = '';
        $recordHostingName = '';
        $recordEmailName = '';
        $recordNgName = '';
        $recordSslName = '';
        $recordWebName = '';

        foreach ($rows as $row) {

            $totalPrice += round($row['amount'], 2);

            $content .= rtrim($row['product_name'], ',');

            /*
            |--------------------------------------------------------------------------
            | DOMAIN REGISTRATION
            |--------------------------------------------------------------------------
            */

            if ($row['product'] === 'Domain Registration') {

                $productName = $row['product_name'];
                $billing = $row['billing'];
                $cartId = $row['cart_id'];
                $domain = $row['domain'];

                $product = 'domain';
                $paymentId = $data['id'];
                $status = $data['status'];
                $ref = $data['ref'];
                $userId = $this->userId;
                $amount = $row['amount'];

                $details = "Payment for $productName";

                $transactionStmt = $this->pdo->prepare(
                    "INSERT INTO `transactions`
                    (`user_id`, `transaction_id`, `reference`, `product`, `product_name`, `amount`, `details`, `status`)
                    VALUES (?,?,?,?,?,?,?,?)"
                );

                $transactionStmt->execute([
                    $userId,
                    $paymentId,
                    $ref,
                    $product,
                    $productName,
                    $amount,
                    $details,
                    $status
                ]);

                $tld = substr($domain, strpos($domain, '.') + 1);

                $ngTld = [
                    'ng',
                    'com.ng',
                    'org.ng',
                    'gov.ng',
                    'edu.ng',
                    'net.ng',
                    'sch.ng',
                    'name.ng',
                    'mobi.ng',
                    'mil.ng',
                    'i.ng'
                ];

                if (in_array($tld, $ngTld)) {

                    $domainResponse = $this->regNgDomain(
                        $productName,
                        $billing,
                        $cartId,
                        $domain,
                        $amount
                    );

                    $domain_status = $domainResponse['status'] ?? 'unknown';
                    $domain_message = $domainResponse['message'] ?? 'unknown';
                    $ng_bonus = $domainResponse['bonus'] ?? 0;

                } else {

                    $domainResponse = $this->regDomain(
                        $productName,
                        $billing,
                        $cartId,
                        $domain,
                        $amount
                    );

                    $domain_status = $domainResponse['status'] ?? 'unknown';
                    $domain_message = $domainResponse['message'] ?? 'unknown';
                    $domain_bonus = $domainResponse['bonus'] ?? 0;
                }
            }

            /*
            |--------------------------------------------------------------------------
            | SSL REGISTRATION
            |--------------------------------------------------------------------------
            */

            if ($row['product'] === 'SSL Registration') {

                $productName = $row['product_name'];
                $billing = $row['billing'];
                $cartId = $row['cart_id'];
                $domain = $row['domain'];

                $product = 'ssl certificate';
                $paymentId = $data['id'];
                $status = $data['status'];
                $ref = $data['ref'];
                $userId = $this->userId;
                $amount = $row['amount'];

                $details = "Payment for $productName";

                $transactionStmt = $this->pdo->prepare(
                    "INSERT INTO `transactions`
                    (`user_id`, `transaction_id`, `reference`, `product`, `product_name`, `amount`, `details`, `status`)
                    VALUES (?,?,?,?,?,?,?,?)"
                );

                $transactionStmt->execute([
                    $userId,
                    $paymentId,
                    $ref,
                    $product,
                    $productName,
                    $amount,
                    $details,
                    $status
                ]);

                $sslResponse = $this->regSsl(
                    $productName,
                    $billing,
                    $cartId,
                    $domain,
                    $amount
                );

                $ssl_status = $sslResponse['status'] ?? 'unknown';
                $ssl_message = $sslResponse['message'] ?? 'unknown';
                $ssl_bonus = $sslResponse['bonus'] ?? 0;
            }

            /*
            |--------------------------------------------------------------------------
            | HOSTING REGISTRATION
            |--------------------------------------------------------------------------
            */

            if ($row['product'] === 'Hosting Registration') {

                $productName = strtolower($row['product_name']);
                $billing = $row['billing'];
                $cartId = $row['cart_id'];
                $domain = $row['domain'];

                $product = 'hosting';
                $cText = 'Cpanel';

                $paymentId = $data['id'];
                $status = $data['status'];
                $ref = $data['ref'];
                $userId = $this->userId;
                $amount = $row['amount'];

                $details = "Payment for $productName";

                $expiryDate = null;

                $transactionStmt = $this->pdo->prepare(
                    "INSERT INTO `transactions`
                    (`user_id`, `transaction_id`, `reference`, `product`, `product_name`, `amount`, `details`, `status`)
                    VALUES (?,?,?,?,?,?,?,?)"
                );

                $transactionStmt->execute([
                    $userId,
                    $paymentId,
                    $ref,
                    $product,
                    $productName,
                    $amount,
                    $details,
                    $status
                ]);

                if ($billing === 'year') {
                    $expiryDate = date('Y-m-d H:i:s', strtotime('+1 year'));
                }

                if ($billing === 'quarter') {
                    $expiryDate = date('Y-m-d H:i:s', strtotime('+3 months'));
                }

                if ($billing === 'month') {
                    $expiryDate = date('Y-m-d H:i:s', strtotime('+1 month'));
                }

                $hostingResponse = $this->regHosting(
                    $expiryDate,
                    $productName,
                    $billing,
                    $cartId,
                    $domain,
                    $cText,
                    $amount
                );

                $hosting_status = $hostingResponse['status'] ?? 'unknown';
                $hosting_message = $hostingResponse['message'] ?? 'unknown';
                $hosting_bonus = $hostingResponse['bonus'] ?? 0;
            }

            /*
            |--------------------------------------------------------------------------
            | EMAIL REGISTRATION
            |--------------------------------------------------------------------------
            */

            if ($row['product'] === 'Email Registration') {

                $productName = $row['product_name'];
                $billing = $row['billing'];
                $cartId = $row['cart_id'];
                $domain = $row['domain'];

                $product = 'email';
                $paymentId = $data['id'];
                $status = $data['status'];
                $ref = $data['ref'];
                $userId = $this->userId;
                $amount = $row['amount'];

                $details = "Payment for $productName";

                $transactionStmt = $this->pdo->prepare(
                    "INSERT INTO `transactions`
                    (`user_id`, `transaction_id`, `reference`, `product`, `product_name`, `amount`, `details`, `status`)
                    VALUES (?,?,?,?,?,?,?,?)"
                );

                $transactionStmt->execute([
                    $userId,
                    $paymentId,
                    $ref,
                    $product,
                    $productName,
                    $amount,
                    $details,
                    $status
                ]);

                $emailResponse = $this->regEmail(
                    $productName,
                    $billing,
                    $cartId,
                    $domain,
                    $amount
                );

                $email_status = $emailResponse['status'] ?? 'unknown';
                $email_message = $emailResponse['message'] ?? 'unknown';
                $email_bonus = $emailResponse['bonus'] ?? 0;
            }

            /*
            |--------------------------------------------------------------------------
            | WEB APPLICATION
            |--------------------------------------------------------------------------
            */

            if ($row['product'] === 'Web application') {

                $productName = $row['product_name'];
                $cartId = $row['cart_id'];
                $domain = $row['domain'];

                $product = 'web application';
                $paymentId = $data['id'];
                $status = $data['status'];
                $ref = $data['ref'];
                $userId = $this->userId;
                $amount = $row['amount'];

                $details = "Payment for $productName";

                $transactionStmt = $this->pdo->prepare(
                    "INSERT INTO `transactions`
                    (`user_id`, `transaction_id`, `reference`, `product`, `product_name`, `amount`, `details`, `status`)
                    VALUES (?,?,?,?,?,?,?,?)"
                );

                $transactionStmt->execute([
                    $userId,
                    $paymentId,
                    $ref,
                    $product,
                    $productName,
                    $amount,
                    $details,
                    $status
                ]);

                $webResponse = $this->webApp(
                    $productName,
                    $cartId,
                    $domain,
                    $amount
                );

                $web_status = $webResponse['status'] ?? 'unknown';
                $web_message = $webResponse['message'] ?? 'unknown';
                $web_bonus = $webResponse['bonus'] ?? 0;
            }

            /*
            |--------------------------------------------------------------------------
            | DOMAIN TRANSFER
            |--------------------------------------------------------------------------
            */

            if ($row['product'] === 'Domain Transfer') {

                $productName = $row['product_name'];
                $billing = $row['billing'];
                $cartId = $row['cart_id'];
                $authCode = $row['domain'];

                $product = 'domain';
                $paymentId = $data['id'];
                $status = $data['status'];
                $ref = $data['ref'];
                $userId = $this->userId;
                $amount = $row['amount'];

                $details = "Payment for $productName";

                $transactionStmt = $this->pdo->prepare(
                    "INSERT INTO `transactions`
                    (`user_id`, `transaction_id`, `reference`, `product`, `product_name`, `amount`, `details`, `status`)
                    VALUES (?,?,?,?,?,?,?,?)"
                );

                $transactionStmt->execute([
                    $userId,
                    $paymentId,
                    $ref,
                    $product,
                    $productName,
                    $amount,
                    $details,
                    $status
                ]);

                $url = "";

                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, $url);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);

                $response = curl_exec($ch);

                curl_close($ch);

                $domainResponse = $this->regDomain(
                    $productName,
                    $billing,
                    $cartId,
                    $authCode,
                    $amount,
                    $amount
                );

                $domain_status = $domainResponse['status'] ?? 'unknown';
                $domain_message = $domainResponse['message'] ?? 'unknown';
                $domain_bonus = $domainResponse['bonus'] ?? 0;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Referral bonuses
        |--------------------------------------------------------------------------
        */

        $totalBonus =
            $hosting_bonus +
            $domain_bonus +
            $ng_bonus +
            $ssl_bonus +
            $email_bonus +
            $web_bonus;

        if ($hosting_bonus > 0) {
            $recordHostingName = 'hosting';
            $hostingBonus = $hosting_bonus;
        }

        if ($domain_bonus > 0) {
            $recordDomainName = 'domain';
            $domainBonus = $domain_bonus;
        }

        if ($ng_bonus > 0) {
            $recordNgName = 'domain';
            $ngBonus = $ng_bonus;
        }

        if ($ssl_bonus > 0) {
            $recordSslName = 'SSL';
            $sslBonus = $ssl_bonus;
        }

        if ($email_bonus > 0) {
            $recordEmailName = 'email';
            $emailBonus = $email_bonus;
        }

        if ($web_bonus > 0) {
            $recordWebName = 'web app';
            $webBonus = $web_bonus;
        }

        /*
        |--------------------------------------------------------------------------
        | Process referral bonus
        |--------------------------------------------------------------------------
        */

        if ($totalBonus > 0) {
            $this->referalBonus($totalBonus);
        }

        $this->recordReferals(
            $recordDomainName,
            $recordHostingName,
            $recordEmailName,
            $recordNgName,
            $recordSslName,
            $recordWebName,
            $domainBonus,
            $hostingBonus,
            $ngBonus,
            $emailBonus,
            $sslBonus,
            $webBonus
        );

        $this->SendTransactionMail(date('Y-m-d'));

        /*
        |--------------------------------------------------------------------------
        | Final response
        |--------------------------------------------------------------------------
        */

        echo json_encode([
            'status' => 'successful',
            'message' => 'Product added successfully',

            'domain_status' => $domain_status,
            'hosting_status' => $hosting_status,
            'ssl_status' => $ssl_status,
            'email_status' => $email_status,
            'web_status' => $web_status,

            'domain_message' => $domain_message,
            'hosting_message' => $hosting_message,
            'ssl_message' => $ssl_message,
            'email_message' => $email_message,
            'web_message' => $web_message
        ]);
    }

    public function TopupSuccessful(){
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
            return;
        }

        $data = json_decode(file_get_contents("php://input"), true);

        $paymentId = $data['id'];
        $status = $data['status'];
        $ref = $data['ref'];
        $userId = $this->userId;
        $amount = $data['amount'];
        $details = "Payment for account top up.";

        $stmt = $this->pdo->prepare("INSERT INTO `transactions`(`user_id`, `transaction_id`, `reference`, `amount`, `details`, `status`) VALUES (?,?,?,?,?,?)");
        $stmt->execute([$userId, $paymentId, $ref, $amount, $details, $status]);

        $this->topUp($amount);
    }

    private function referalBonus($totalPrice){
        $getReferralId = $this->pdo->prepare("SELECT * FROM users WHERE user_id = ?");
        $getReferralId->execute([$this->userId]);

        if ($getReferralId->rowCount() < 1){
            return [
                "status" => "error",
                "message" => "User do not exist"
            ];
        }

        $rows = $getReferralId->fetch(PDO::FETCH_ASSOC);

        $referralCode = $rows['referred_by'];

        if (!$referralCode){
            return [
                "status" => "error",
                "message" => "Was not referred"
            ];
        }

        $stmt = $this->pdo->prepare("SELECT * FROM `affiliate_user_account` WHERE referral_code = ?");
        $stmt->execute([$referralCode]);

        if ($stmt->rowCount() < 0){
            return [
                "status" => "error",
                "message" => "Referral account do not exist"
            ];
        }

        $referalAccount = $stmt->fetch(PDO::FETCH_ASSOC);

        $totalEarning = $referalAccount['total_earnings'] + $totalPrice;
        $balance = $referalAccount['balance'] + $totalPrice;

        $updateReferralAccount = $this->pdo->prepare("UPDATE `affiliate_user_account` SET `total_earnings`='?',`balance`='?' WHERE referral_code = ?");
        $updateReferralAccount->execute([$totalEarning, $balance, $referralCode]);

        return [
            "status" => "success",
            "message" => "Bonus added successfully"
        ];
    }

    private function recordReferals(
        $recordDomainName, $recordHostingName, $recordEmailName, $recordNgName, $recordSslName,
        $recordWebName, $domainBonus, $hostingBonus, $ngBonus, $emailBonus, $sslBonus, $webBonus){

        $getReferralId = $this->pdo->prepare("SELECT * FROM users WHERE user_id = ?");
        $getReferralId->execute([$this->userId]);

        if ($getReferralId->rowCount() < 1){
            return [
                "status" => "error",
                "message" => "User do not exist"
            ];
        }

        $rows = $getReferralId->fetch(PDO::FETCH_ASSOC);

        $referralCode = $rows['referred_by'];

        if (!$referralCode){
            return [
                "status" => "error",
                "message" => "Was not referred"
            ];
        }

        $records = [
            [$recordDomainName, $domainBonus],
            [$recordHostingName, $hostingBonus],
            [$recordEmailName, $emailBonus],
            [$recordNgName, $ngBonus],
            [$recordSslName, $sslBonus],
            [$recordWebName, $webBonus]
        ];

        $stmt = $this->pdo->prepare("INSERT INTO `referal_history`(`referer_id`, `refered_id`, `product`, `commission`, `transaction`) VALUES (?,?,?,?,?)");

        foreach($records as $record){
            if (!$record[0]){
                continue;
            }

            $stmt->execute([$referralCode, $this->userId, $record[0], $record[1], "successful"]);
        }
    }

    private function regDomain($productName, $billing, $cartId, $domain, $amount){
        $productId = uniqid('prod_');
        $product = 'domain';
        $text = 'Manage';
        $url = "/manage-domain?domain=$productName";
        $expiryDate = date('Y-m-d H:i:s', strtotime('+1 year'));

        if (strpos($domain, '.') === false) {
            return [
                'status' => 'error',
                'message' => 'Invalid domain format'
            ];
        }

        $stmt = $this->pdo->prepare("INSERT INTO `products`(`user_id`, `product_id`, `product`, `product_name`, `billing`, `domain`, `url`, `text`, `expiry_date`) VALUES (?,?,?,?,?,?,?,?,?)");
        $result = $stmt->execute([$this->userId, $productId, $product, $productName, $billing, $domain, $url, $text, $expiryDate]);

        if (!$result){
            return [
                'status' => 'error',
                'message' => 'Domain not added to product rows'
            ];
        }

        $stmt = $this->pdo->prepare("DELETE FROM `cart` WHERE cart_id = ? AND user_id = ?");
        $stmt->execute([$cartId, $this->userId]);

        $tld = substr($domain, strpos($domain, '.') + 1);
        $sld = substr($domain, 0, strpos($domain, '.'));

        /*New Call starts*/
        $domain = strtolower(trim($domain));

        $apiKey = $this->dynadotApiKey;
        $apiSecret = $this->dynadotApiSecret;

        $url = "https://api.dynadot.com/restful/v2/domains/{$domain}/register";

        if ($tld == "ca") {
            $body = [
                "domain" => [
                    "duration" => 1,
                    "privacy" => "off",

                    "registrant_contact" => [
                        "name" => "osemen silas",
                        "email" => "osemensilas@gmail.com",
                        "phone_number" => "4165551234",
                        "phone_cc" => "1",
                        "address1" => "123 Example Street",
                        "city" => "Toronto",
                        "state" => "ON",
                        "zip" => "M5V 2T6",
                        "country" => "CA",
                    ],

                    "contact_extension" => [
                        "whois_type" => "citizen",
                        "cira_language" => "english",
                        "accept_cira_agreement" => true,
                        "tld" => "ca"
                    ]
                ]
            ];
        } else {
            $body = [
                "domain" => [
                    "duration" => 1,
                    "privacy" => "off",

                    "registrant_contact" => [
                        "name" => "osemen silas",
                        "email" => "osemensilas@gmail.com",
                        "phone_number" => "09054060454",
                        "phone_cc" => "234",
                        "address1" => "Lord Shepher Street",
                        "city" => "Abuja",
                        "state" => "FCT",
                        "zip" => "900001",
                        "country" => "NG"
                    ]
                ]
            ];
        }

        // Request body
        

        $requestBody = json_encode($body);

        echo "<pre>";
        echo json_encode($body, JSON_PRETTY_PRINT);
        echo "</pre>";
        exit;

        // Generate UUID for X-Request-ID
        $xRequestId = sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff)
        );

        // The full path, NOT the complete URL
        $fullPathAndQuery = parse_url($url, PHP_URL_PATH);

        // Build the string Dynadot requires
        $stringToSign =
            $apiKey . "\n" .
            $fullPathAndQuery . "\n" .
            $xRequestId . "\n" .
            $requestBody;

        // Generate HMAC-SHA256 signature
        $signature = base64_encode(
            hash_hmac(
                'sha256',
                $stringToSign,
                $apiSecret,
                true
            )
        );

        // Make request
        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $requestBody,
            CURLOPT_HTTPHEADER => [
                "Content-Type: application/json",
                "Accept: application/json",
                "Authorization: Bearer " . $apiKey,
                "X-Request-ID: " . $xRequestId,
                "X-Signature: " . $signature
            ],
        ]);

        $response = curl_exec($ch);

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);

        curl_close($ch);

        echo "HTTP Code: " . $httpCode . PHP_EOL;

        if ($curlError) {
            echo "cURL Error: " . $curlError . PHP_EOL;
        }

        $data = json_decode($response, true);

        print_r($data);
        /*New Call ends*/

        if ($data['code'] != 200) {
            return [
                'status' => 'error',
                'message' => 'Failed to connect to dynadot API'
            ];
        }

        $getReferralId = $this->pdo->prepare("SELECT * FROM users WHERE user_id = ?");
        $getReferralId->execute([$this->userId]);

        if ($getReferralId->rowCount() < 1){
            return [
                "status" => "error",
                "message" => "User do not exist"
            ];
        }

        $rows = $getReferralId->fetch(PDO::FETCH_ASSOC);

        $referralCode = $rows['referred_by'];

        if ($referralCode){
            $this->bonus = 3000;
        
            $tld = substr($domain, strpos($domain, '.') + 1);

            if ($tld == "com"){
                $this->bonus = 2000;
            }

            $insertReferralHistory = $this->pdo->prepare("INSERT INTO `referral_bonus`(`user_id`, `referral_id`, `product`, `package`, `amount`, `bonus`) VALUES (?,?,?,?,?,?)");
            $insertReferralHistory->execute([$this->userId, $referralCode, $productName, $domain, $amount, $this->bonus]);
            
            return [
                'status' => 'success',
                'message' => 'Product added to cart and registered on enom',
                'bonus' => $this->bonus
            ];
        }

        return [
            'status' => 'success',
            'message' => 'Product added to cart and registered on enom',
            'bonus' => $this->bonus
        ];
    }

    private function regNgDomain($productName, $billing, $cartId, $domain, $amount){

        $productId = uniqid('prod_');
        $product = 'domain';
        $text = 'Manage';
        $url = "/manage-domain?domain=$productName";
        $expiryDate = date('Y-m-d H:i:s', strtotime('+1 year'));

        if (strpos($domain, '.') === false) {
            return [
                'status' => 'error',
                'message' => 'Invalid domain format'
            ];
        }

        $stmt = $this->pdo->prepare("INSERT INTO `products`(`user_id`, `product_id`, `product`, `product_name`, `billing`, `domain`, `url`, `text`, `expiry_date`) VALUES (?,?,?,?,?,?,?,?,?)");
        $result = $stmt->execute([$this->userId, $productId, $product, $productName, $billing, $domain, $url, $text, $expiryDate]);

        if (!$result){
            return [
                'status' => 'error',
                'message' => 'Domain not added to product rows'
            ];
        }

        $endpoint   = "https://whogohost.com/host/modules/addons/DomainsReseller/api/index.php";
        $action     = "/order/domains/register";
        $params     = [
            "domain"    => $domain,
            "regperiod" => "1",
            "nameservers" => [
                "ns1" => "ns1.iruhost.com",
                "ns2" => "ns2.iruhost.com",
            ],
            "contacts"  => [
                    "registrant" => [
                    "firstname" => "Osemen",
                    "lastname" => "Silas",
                    "fullname" => "Osemen Silas",
                    "companyname"  => "Iruap Tech Studio Limited",
                    "email"  => "osemensilas@gmail.com",
                    "address1"  => "FCT Abuja",
                    "address2"  => "",
                    "city"  => "Duste",
                    "state"  => "ABuja",
                    "zipcode"  => "110001",
                    "country"  => "Nigeria",
                    "phonenumber" => "+2349054060454"
                ],
                "tech" => [
                    "firstname" => "Osemen",
                    "lastname" => "Oseobonoite",
                    "fullname" => "Osemen Oseobonoite",
                    "companyname"  => "Iruap Tech Studio Limited",
                    "email"  => "osemensilas@gmail.com",
                    "address1"  => "FCT Abuja",
                    "address2"  => "",
                    "city"  => "Dutse",
                    "state"  => "Abuja",
                    "zipcode"  => "901101",
                    "country"  => "Nigeria",
                    "phonenumber" => "+2349054060454"
                ],
                "billing" => [
                    "firstname" => "Osemen",
                    "lastname" => "Oseobonite",
                    "fullname" => "Osemen Oseobonite",
                    "companyname"  => "Iruap Tech Studio Limited",
                    "email"  => "osemensilas@gmail.com",
                    "address1"  => "FCT Abuja",
                    "address2"  => "",
                    "city"  => "Dutse",
                    "state"  => "Abuja",
                    "zipcode"  => "901101",
                    "country"  => "Nigeria",
                    "phonenumber" => "+2349054060454"
                ],
                "admin" => [
                    "firstname" => "Osemen",
                    "lastname" => "Oseobonoite",
                    "fullname" => "Osemen Oseobonoite",
                    "companyname"  => "Iruap Tech Studio Limited",
                    "email"  => "contact@iruhost.com",
                    "address1"  => "FCT Abuja",
                    "address2"  => "",
                    "city"  => "Dutse",
                    "state"  => "Abuja",
                    "zipcode"  => "901101",
                    "country"  => "Nigeria",
                    "phonenumber" => "+2349054060454"
                ],
            ]
        ];
        $headers = [
            "username: " . $this->whogohostUsername,
            "token: ". base64_encode(hash_hmac("sha256", $this->whogohostApi, "$this->whogohostUsername:".gmdate("y-m-d H")))
        ];

        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, "{$endpoint}{$action}");
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($params));
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

        $response = curl_exec($curl);
        curl_close($curl);

        if (!$response) {
            return [
                'status' => 'error',
                'message' => 'Failed to connect to whogohost API'
            ];
        }

        if ($response !== "success"){
            return [
                'status' => 'error',
                'message' => 'Failed to connect to whogohost API'
            ];
        }

        $getReferralId = $this->pdo->prepare("SELECT * FROM users WHERE user_id = ?");
        $getReferralId->execute([$this->userId]);

        if ($getReferralId->rowCount() < 1){
            return [
                "status" => "error",
                "message" => "User do not exist"
            ];
        }

        $rows = $getReferralId->fetch(PDO::FETCH_ASSOC);

        $referralCode = $rows['referred_by'];

        $this->bonus = 1000;
        
        $tld = substr($domain, strpos($domain, '.') + 1);

        if ($tld == "com.ng"){
            $this->bonus = 1000;
        }

        if ($referralCode){
            $insertReferralHistory = $this->pdo->prepare("INSERT INTO `referral_bonus`(`user_id`, `referral_id`, `product`, `package`, `amount`, `bonus`) VALUES (?,?,?,?,?,?)");
            $insertReferralHistory->execute([$this->userId, $referralCode, $productName, $domain, $amount, $this->bonus]);
        }

        return [
            'status' => 'success',
            'message' => 'Product added to cart and registered on enom',
            'bonus' => $this->bonus
        ];
    }

    private function regSsl($productName, $billing, $cartId, $domain, $amount){
        $productId = uniqid('prod_');
        $product = 'SSL';
        $text = 'Manage';
        $url = "/manage-ssl?ssl=$productName";
        $expiryDate = date('Y-m-d H:i:s', strtotime('+1 year'));

        $stmt = $this->pdo->prepare("INSERT INTO `products`(`user_id`, `product_id`, `product`, `product_name`, `billing`, `domain`, `url`, `text`, `expiry_date`) VALUES (?,?,?,?,?,?,?,?,?)");
        $result = $stmt->execute([$this->userId, $productId, $product, $productName, $billing, $domain, $url, $text, $expiryDate]);

        if ($result){
            $stmt = $this->pdo->prepare("DELETE FROM `cart` WHERE cart_id = ? AND user_id = ?");
            $stmt->execute([$cartId, $this->userId]);

            $getReferralId = $this->pdo->prepare("SELECT * FROM users WHERE user_id = ?");
            $getReferralId->execute([$this->userId]);

            if ($getReferralId->rowCount() < 1){
                return [
                    "status" => "error",
                    "message" => "User do not exist"
                ];
            }

            $rows = $getReferralId->fetch(PDO::FETCH_ASSOC);

            $referralCode = $rows['referred_by'];
            $this->bonus = 1000;

            if ($referralCode){            
                $tld = substr($domain, strpos($domain, '.') + 1);

                if ($tld == "com.ng"){
                    $this->bonus = 1000;
                }

                $insertReferralHistory = $this->pdo->prepare("INSERT INTO `referral_bonus`(`user_id`, `referral_id`, `product`, `package`, `amount`, `bonus`) VALUES (?,?,?,?,?,?)");
                $insertReferralHistory->execute([$this->userId, $referralCode, $productName, $domain, $amount, $this->bonus]);
            }
            
            return [
                'status' => 'success',
                'message' => 'SSL Created',
                'bonus' => $this->bonus
            ];
        }

        return [
            'status' => 'error',
            'message' => 'Unknown error occurred'
        ];
    }

    
    private function regEmail($productName, $billing, $cartId, $domain, $amount){
        $this->pdo->beginTransaction();

        try {

            $productId = uniqid('prod_');
            $product = 'email';
            $text = 'Manage';
            $hostingName = '';

            /*
            * Determine email package
            */
            $packages = [
                'Starter' => [
                    'name' => 'basic_email',
                    'limit' => 5
                ],
                'Professional' => [
                    'name' => 'professional_email',
                    'limit' => 15
                ],
                'Premium' => [
                    'name' => 'premium_email',
                    'limit' => 30
                ],
                'Enterprise' => [
                    'name' => 'enterprise_email',
                    'limit' => 100
                ]
            ];

            if (!isset($packages[$productName])) {
                throw new Exception('Invalid email product');
            }

            $hostingName = $packages[$productName]['name'];
            $mailboxLimit = $packages[$productName]['limit'];

            /*
            * Calculate expiry date
            * Currently following the annual billing pattern
            */
            $expiryDate = date(
                'Y-m-d H:i:s',
                strtotime('+1 year')
            );

            /*
            * Generate management URL
            */
            $url = "/manage-email?email=" . urlencode($domain) .
                "&id=" . urlencode($productId);

            /*
            * Insert product record
            */
            $stmt = $this->pdo->prepare("
                INSERT INTO products
                (user_id, product_id, product, product_name, billing,
                domain, url, text, expiry_date)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $result = $stmt->execute([
                $this->userId,
                $productId,
                $product,
                $hostingName,
                $billing,
                $domain,
                $url,
                $text,
                $expiryDate
            ]);

            if (!$result) {
                throw new Exception('Error inserting email product to database');
            }

            /*
            * Delete item from cart
            */
            $stmtDel = $this->pdo->prepare("
                DELETE FROM cart
                WHERE cart_id = ? AND user_id = ?
            ");

            $delete = $stmtDel->execute([
                $cartId,
                $this->userId
            ]);

            if (!$delete || $stmtDel->rowCount() !== 1) {
                throw new Exception('Error deleting email from cart');
            }

            /*
            * Get user information
            */
            $stmtUser = $this->pdo->prepare("
                SELECT * FROM users WHERE user_id = ?
            ");

            $stmtUser->execute([$this->userId]);

            $userRow = $stmtUser->fetch(PDO::FETCH_ASSOC);

            if (!$userRow) {
                throw new Exception('User not found');
            }

            $userEmail = $userRow['email'];
            $clientName = $userRow['firstname'] . " " . $userRow['lastname'];

            /*
            * Generate unique cPanel username
            * cPanel username must not exceed 16 characters
            */
            $baseUsername = strtolower(
                preg_replace('/[^a-zA-Z0-9]/', '', explode('.', $domain)[0])
            );

            $baseUsername = substr($baseUsername, 0, 12);

            if (empty($baseUsername)) {
                $baseUsername = 'emailuser';
            }

            $username = $baseUsername;

            $checkUsername = $this->pdo->prepare("
                SELECT username FROM hosting WHERE username = ?
                UNION
                SELECT username FROM email WHERE username = ?
            ");

            $attempt = 0;

            do {

                if ($attempt > 0) {
                    $username = substr($baseUsername, 0, 12) .
                        random_int(100, 999);
                }

                $checkUsername->execute([$username, $username]);

                $exists = $checkUsername->fetch(PDO::FETCH_ASSOC);

                $attempt++;

                if ($attempt > 100) {
                    throw new Exception('Unable to generate unique cPanel username');
                }

            } while ($exists);

            /*
            * Generate secure cPanel password
            */
            $password = $this->generateSecurePassword();

            /*
            * Create full cPanel account through WHM API
            */
            $apiResponse = $this->createCpanelAccount(
                $username,
                $domain,
                $password,
                $hostingName,
                $userEmail
            );

            if (empty($apiResponse['success'])) {
                throw new Exception($apiResponse['message'] ?? 'Unable to create email hosting account');
            }

            /*
            * Encrypt cPanel password for storage
            */
            $encryptedPassword = openssl_encrypt(
                $password,
                'AES-256-CBC',
                $this->encryptionKey,
                0,
                $this->encryptionIV
            );

            if ($encryptedPassword === false) {
                throw new Exception('Error encrypting cPanel password');
            }

            /*
            * Update product URL
            */
            $productStmt = $this->pdo->prepare("
                UPDATE products
                SET url = ?
                WHERE user_id = ? AND product_id = ?
            ");

            $productStmtResult = $productStmt->execute([
                $url,
                $this->userId,
                $productId
            ]);

            if (!$productStmtResult) {
                throw new Exception('Error updating email product URL');
            }

            /*
            * Commit transaction
            */
            $this->pdo->commit();

            /*
            * Calculate referral bonus
            */
            $getReferralId = $this->pdo->prepare("
                SELECT * FROM users WHERE user_id = ?
            ");

            $getReferralId->execute([$this->userId]);

            if ($getReferralId->rowCount() < 1) {
                return [
                    'status' => 'error',
                    'message' => 'User does not exist'
                ];
            }

            $rows = $getReferralId->fetch(PDO::FETCH_ASSOC);

            $referralCode = $rows['referred_by'];

            $this->bonus = $amount * $this->referralPercentage;

            if ($referralCode) {

                $insertReferralHistory = $this->pdo->prepare("
                    INSERT INTO referral_bonus
                    (user_id, referral_id, product, package, amount, bonus)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");

                $insertReferralHistory->execute([
                    $this->userId,
                    $referralCode,
                    $productName,
                    $domain,
                    $amount,
                    $this->bonus
                ]);
            }

            return [
                'status' => 'success',
                'message' => 'Email hosting account created successfully',
                'data' => [
                    'username' => $apiResponse['username'],
                    'domain' => $apiResponse['domain'],
                    'url' => $url,
                    'package' => $hostingName,
                    'mailbox_limit' => $mailboxLimit
                ],
                'bonus' => $this->bonus
            ];

        } catch (Exception $e) {

            /*
            * Rollback database transaction
            */
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            /*
            * Log error for debugging
            */
            error_log("Email registration error: " . $e->getMessage());

            return [
                'status' => 'error',
                'message' => $e->getMessage()
            ];
        }
    }
    
    private function regHosting($expiryDate, $productName, $billing, $cartId, $domain, $cText, $amount){
        $this->pdo->beginTransaction();
        
        try {
            $productId = uniqid('prod_');
            $product = 'hosting';
            $hostingName = $productName;
            $text = $cText;

            // Insert product record
            $stmt = $this->pdo->prepare("INSERT INTO `products`(`user_id`, `product_id`, `product`, `product_name`, `billing`, `domain`, `url`, `text`, `expiry_date`) VALUES (?,?,?,?,?,?,?,?,?)");
            $result = $stmt->execute([$this->userId, $productId, $product, $hostingName, $billing, $domain, "", $text, $expiryDate]);

            if (!$result){
                throw new Exception('Error inserting product to database');
            }

            // Delete from cart
            $stmtDel = $this->pdo->prepare("DELETE FROM `cart` WHERE cart_id = ? AND user_id = ?");
            $delete = $stmtDel->execute([$cartId, $this->userId]);

            if (!$delete){
                throw new Exception('Error deleting from cart');
            }

            // Get user information
            $stmtUser = $this->pdo->prepare("SELECT * FROM users WHERE user_id = ?");
            $stmtUser->execute([$this->userId]);
            $userRow = $stmtUser->fetch();

            if (!$userRow) {
                throw new Exception('User not found');
            }

            $userEmail = $userRow['email'];
            $clientName = $userRow['firstname'] . " " . $userRow['lastname'];

            // Generate unique cPanel username (max 16 characters)
            $username = substr($domain, 0, strpos($domain, '.') ?: strlen($domain));

            $checkUsers = $this->pdo->prepare("SELECT * FROM hosting WHERE username = ?");
            $checkUsers->execute([$username]);

            if ($checkUsers->rowCount() > 0){
                $username .= rand(100, 999);
            }
            // Generate secure password
            $password = $this->generateSecurePassword();

            // Create cPanel account via WHM API
            $apiResponse = $this->createCpanelAccount($username, $domain, $password, $hostingName, $userEmail);

            if (!$apiResponse['success']) {
                throw new Exception($apiResponse['message']);
            }

            // Encrypt password for storage (if needed)
            $encryptedPassword = openssl_encrypt(
                $password, 
                'AES-256-CBC', 
                $this->encryptionKey, 
                0, 
                $this->encryptionIV
            );

            // Insert hosting details
            $stmt = $this->pdo->prepare("INSERT INTO `hosting`(`user_id`, `product_id`, `product`, `product_name`, `billing`, `domain`, `password`, `username`, `expiry_date`) VALUES (?,?,?,?,?,?,?,?,?)");
            $insert = $stmt->execute([
                $this->userId, 
                $productId, 
                $product, 
                $hostingName, 
                $billing, 
                $domain, 
                $encryptedPassword, 
                $username, 
                $expiryDate
            ]);
            
            if (!$insert) {
                throw new Exception('Error inserting hosting details');
            }

            $productStmt = $this->pdo->prepare("UPDATE `products` SET `url`=? WHERE user_id = ? AND product_id = ?");
            $productStmtResult = $productStmt->execute([
                $username,
                $this->userId, 
                $productId
            ]);

            if (!$productStmtResult){
                throw new Exception('Error updating product url');
            }

            $whmCreate = false;

            if (in_array($productName, ['reseller_starter', 'reseller_growth', 'reseller_pro', 'reseller_enterprise'], true)) {
                $limits = [
                    'reseller_starter'    => 25,
                    'reseller_growth'     => 50,
                    'reseller_pro'        => 75,
                    'reseller_enterprise' => 100,
                ];

                try {
                    $createWHMResponse = $this->converToWHM($username, $limits[$productName]);
                    $whmCreate = !empty($createWHMResponse['success']);
                } catch (Exception $e) {
                    error_log("Reseller conversion failed for {$username}: " . $e->getMessage());
                    $whmCreate = false;
                }
            }

            // Send email notification
            $this->sendHostingMessage(
                $apiResponse['username'],
                $password,
                $apiResponse['domain'],
                $apiResponse['ip'],
                $userEmail,
                $clientName,
                $whmCreate
            );

            // Commit transaction
            $this->pdo->commit();

            $getReferralId = $this->pdo->prepare("SELECT * FROM users WHERE user_id = ?");
            $getReferralId->execute([$this->userId]);

            if ($getReferralId->rowCount() < 1){
                return [
                    "status" => "error",
                    "message" => "User do not exist"
                ];
            }

            $rows = $getReferralId->fetch(PDO::FETCH_ASSOC);

            $referralCode = $rows['referred_by'];
            $this->bonus = $amount * $this->referralPercentage;

            if ($referralCode){
                $insertReferralHistory = $this->pdo->prepare("INSERT INTO `referral_bonus`(`user_id`, `referral_id`, `product`, `package`, `amount`, `bonus`) VALUES (?,?,?,?,?,?)");
                $insertReferralHistory->execute([$this->userId, $referralCode, $productName, $domain, $amount, $this->bonus]);
            }

            return [
                'status' => 'success',
                'message' => 'Hosting account created successfully',
                'data' => [
                    'username' => $apiResponse['username'],
                    'domain' => $apiResponse['domain'],
                    'url' => ""
                ],
                'bonus' => $this->bonus
            ];

        } catch (Exception $e) {
            // Rollback on error
            $this->pdo->rollBack();
            
            // Log error for debugging
            error_log("Hosting registration error: " . $e->getMessage());
            
            return [
                'status' => 'error',
                'message' => $e->getMessage()
            ];
        }
    }

    private function converToWHM($username, $accountLimit = 0){
        $server = "https://{$this->whmHostname}:2087/json-api/setupreseller";

        $query = http_build_query([
            "user" => $username
        ]);

        $curl = curl_init();

        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 0);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, 0);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($curl, CURLOPT_URL, $server . "?" . $query);

        $headers = [
            "Authorization: whm {$this->whmUsername}:{$this->whmApiToken}"
        ];

        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

        $response = curl_exec($curl);

        curl_close($curl);

        $result = json_decode($response, true);

        if (!isset($result['metadata']['result']) || $result['metadata']['result'] != 1) {
            throw new Exception("Failed to convert account to reseller");
        }

        // Now apply the account creation limit
        $limitResult = $this->setResellerAccountLimit($username, $accountLimit);

        if (!$limitResult['success']) {
            throw new Exception("Reseller created but failed to set account limit: " . $limitResult['message']);
        }

        return [
            'status' => 'success',
            'success' => true // fixes the bug in regHosting's check
        ];
    }

    private function setResellerAccountLimit($username, $accountLimit = 0){
        $server = "https://{$this->whmHostname}:2087/json-api/setresellerlimits";

        $enableLimit = $accountLimit > 0 ? 1 : 0;

        $query = http_build_query([
            "user" => $username,
            "enable_account_limit" => $enableLimit,
            "account_limit" => $accountLimit,
        ]);

        $curl = curl_init();

        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 0);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, 0);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($curl, CURLOPT_URL, $server . "?" . $query);

        $headers = [
            "Authorization: whm {$this->whmUsername}:{$this->whmApiToken}"
        ];

        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

        $response = curl_exec($curl);

        curl_close($curl);

        $result = json_decode($response, true);

        if (!isset($result['metadata']['result']) || $result['metadata']['result'] != 1) {
            return [
                'success' => false,
                'message' => $result['metadata']['reason'] ?? 'Unknown error setting reseller limit'
            ];
        }

        return [
            'success' => true
        ];
    }

    public function adminRegNgDomain(){

        try{
            $domain = "osemen.name.ng";
            $billing = 'year';
            $productName = "osemen.name.ng";
            $productId = uniqid('prod_');
            $product = 'domain';
            $text = 'Manage';
            $url = "/manage-domain?domain=$productName";
            $expiryDate = date('Y-m-d H:i:s', strtotime('+1 year'));

            if (strpos($domain, '.') === false) {
                return [
                    'status' => 'error',
                    'message' => 'Invalid domain format'
                ];
            }

            $stmt = $this->pdo->prepare("INSERT INTO `products`(`user_id`, `product_id`, `product`, `product_name`, `billing`, `domain`, `url`, `text`, `expiry_date`) VALUES (?,?,?,?,?,?,?,?,?)");
            $result = $stmt->execute([$this->userId, $productId, $product, $productName, $billing, $domain, $url, $text, $expiryDate]);

            if (!$result){
                return [
                    'status' => 'error',
                    'message' => 'Domain not added to product rows'
                ];
            }

            $endpoint   = "https://whogohost.com/host/modules/addons/DomainsReseller/api/index.php";
            $action     = "/order/domains/register";
            $params     = [
                "domain"    => $domain,
                "regperiod" => "1",
                "nameservers" => [
                    "ns1" => "ns1.iruhost.com",
                    "ns2" => "ns2.iruhost.com",
                ],
                "contacts"  => [
                    "registrant" => [
                    "firstname" => "Osemen",
                    "lastname" => "Silas",
                    "fullname" => "Osemen Silas",
                    "companyname"  => "Iruap Tech Studio Limited",
                    "email"  => "osemensilas@gmail.com",
                    "address1"  => "FCT Abuja",
                    "address2"  => "",
                    "city"  => "Duste",
                    "state"  => "ABuja",
                    "zipcode"  => "110001",
                    "country"  => "NG",
                    "phonenumber" => "+2349054060454"
                ],
                "tech" => [
                    "firstname" => "Osemen",
                    "lastname" => "Oseobonoite",
                    "fullname" => "Osemen Oseobonoite",
                    "companyname"  => "Iruap Tech Studio Limited",
                    "email"  => "osemensilas@gmail.com",
                    "address1"  => "FCT Abuja",
                    "address2"  => "",
                    "city"  => "Dutse",
                    "state"  => "Abuja",
                    "zipcode"  => "901101",
                    "country"  => "NG",
                    "phonenumber" => "+2349054060454"
                ],
                "billing" => [
                    "firstname" => "Osemen",
                    "lastname" => "Oseobonite",
                    "fullname" => "Osemen Oseobonite",
                    "companyname"  => "Iruap Tech Studio Limited",
                    "email"  => "osemensilas@gmail.com",
                    "address1"  => "FCT Abuja",
                    "address2"  => "",
                    "city"  => "Dutse",
                    "state"  => "Abuja",
                    "zipcode"  => "901101",
                    "country"  => "NG",
                    "phonenumber" => "+2349054060454"
                ],
                "admin" => [
                    "firstname" => "Osemen",
                    "lastname" => "Oseobonoite",
                    "fullname" => "Osemen Oseobonoite",
                    "companyname"  => "Iruap Tech Studio Limited",
                    "email"  => "osemensilas@gmail.com",
                    "address1"  => "FCT Abuja",
                    "address2"  => "",
                    "city"  => "Dutse",
                    "state"  => "Abuja",
                    "zipcode"  => "901101",
                    "country"  => "NG",
                    "phonenumber" => "+2349054060454"
                ],
            ]
            ];
            $headers = [
                "username: osemensilas@gmail.com",
                "token: ". base64_encode(hash_hmac("sha256", "sKUcg0MeTqQyVvySlVcuk6Erx1G84Al5", "osemensilas@gmail.com:".gmdate("y-m-d H")))
            ];

            $curl = curl_init();
            curl_setopt($curl, CURLOPT_URL, "{$endpoint}{$action}");
            curl_setopt($curl, CURLOPT_POST, true);
            curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($params));
            curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

            $response = curl_exec($curl);
            curl_close($curl);

            if (!$response) {
                return [
                    'status' => 'error',
                    'message' => 'Failed to connect to whogohost API'
                ];
            }

            if ($response !== "success"){
                return [
                    'status' => 'error',
                    'message' => 'Failed to connect to whogohost API'
                ];
            }

            return [
                'status' => 'success',
                'message' => 'Product added to cart and registered on enom'
            ];
        }catch (Exception $e) {
            // Rollback on error
            $this->pdo->rollBack();
            
            // Log error for debugging
            error_log("Hosting registration error: " . $e->getMessage());
            
            return [
                'status' => 'error',
                'message' => $e->getMessage()
            ];
        }
    }
    
    public function adminCreateHosting(){

        try{
        $productId = uniqid('prod_');
        $product = 'hosting';
        $text = 'Cpanel';
        $hostingName = "growth";
        $billing = "month";
        $userId = "iru_6900bb928467e";
        $userEmail = "osemensilas@gmail.com";
        $domain = "osemen.com";
        $password = $this->generateSecurePassword();
        $expiryDate = "2026-11-09 11:55:46";
        $clientName = "Osemen";

        $encryptedPassword = openssl_encrypt($password, 'AES-256-CBC', $this->encryptionKey, 0, $this->encryptionIV);

        $username = substr($domain, 0, strpos($domain, '.') ?: strlen($domain));
        $username = preg_replace('/[^a-zA-Z0-9]/', '', $username); // Remove special chars
        $username = substr($username, 0, 16);

        $checkStmt = $this->pdo->prepare("SELECT COUNT(*) FROM products WHERE product = ? AND product_name = ?");
        $checkStmt->execute(['hosting', $hostingName]);
        if ($checkStmt->fetchColumn() > 0) {
            $username .= rand(100, 999); // make it more unique
        }

        $apiResponse = $this->createCpanelAccount($username, $domain, $password, $hostingName, $userEmail);

        if (!$apiResponse['success']) {
            throw new Exception($apiResponse['message']);
        }

        // Encrypt password for storage (if needed)
        $encryptedPassword = openssl_encrypt(
            $password, 
            'AES-256-CBC', 
            $this->encryptionKey, 
            0, 
            $this->encryptionIV
        );

        // Insert hosting details
        $stmt = $this->pdo->prepare("INSERT INTO `hosting`(`user_id`, `product_id`, `product`, `product_name`, `billing`, `domain`, `password`, `username`, `expiry_date`) VALUES (?,?,?,?,?,?,?,?,?)");
        $insert = $stmt->execute([
            $userId, 
            $productId, 
            $product, 
            $hostingName, 
            $billing, 
            $domain, 
            $encryptedPassword, 
            $username, 
            $expiryDate
        ]);
        
        if (!$insert) {
            throw new Exception('Error inserting hosting details');
        }

        $productStmt = $this->pdo->prepare("UPDATE `products` SET `url`=? WHERE user_id = ? AND product_id = ?");
        $productStmtResult = $productStmt->execute([
            $username,
            $this->userId, 
            $productId
        ]);

        if (!$productStmtResult){
            throw new Exception('Error updating product url');
        }
        
        $this->sendHostingMessage(
            $apiResponse['username'],
            $password,
            $apiResponse['domain'],
            $apiResponse['ip'],
            $userEmail,
            $clientName,
            $whmCreated = false
        );

        // Commit transaction
        $this->pdo->commit();

        return [
            'status' => 'success',
            'message' => 'Hosting account created successfully',
            'data' => [
                'username' => $apiResponse['username'],
                'domain' => $apiResponse['domain'],
                'url' => ""
            ]
        ];

        } catch (Exception $e) {
            // Rollback on error
            $this->pdo->rollBack();
            
            // Log error for debugging
            error_log("Hosting registration error: " . $e->getMessage());
            
            return [
                'status' => 'error',
                'message' => $e->getMessage()
            ];
        }
       
    }

    private function createCpanelAccount($username, $domain, $password, $plan, $email) {
        $api_endpoint = "https://{$this->whmHostname}:2087/json-api/createacct?api.version=1";

        $account_data = [
            'username' => $username,
            'domain' => $domain,
            'password' => $password,
            'plan' => $plan,
            'contactemail' => $email,
        ];

        $curl = curl_init($api_endpoint);

        curl_setopt_array($curl, [
            CURLOPT_SSL_VERIFYHOST => 2, // Set to 2 for production
            CURLOPT_SSL_VERIFYPEER => true, // Set to true for production
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                "Authorization: whm {$this->whmUsername}:{$this->whmApiToken}"
            ],
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($account_data),
            CURLOPT_TIMEOUT => 60,
        ]);

        $result = curl_exec($curl);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);

        if ($result === false) {
            $error = curl_error($curl);
            curl_close($curl);
            
            return [
                'success' => false,
                'message' => 'Unable to reach WHM server: ' . $error
            ];
        }

        curl_close($curl);

        // Log API response for debugging
        $logEntry = date('Y-m-d H:i:s') . " - HTTP {$httpCode} - {$result}\n";
        file_put_contents(__DIR__ . '/whm_log.txt', $logEntry, FILE_APPEND);

        $decoded_result = json_decode($result, true);

        if (!$decoded_result) {
            return [
                'success' => false,
                'message' => 'Invalid JSON response from WHM API'
            ];
        }

        // Check API response
        $reason = $decoded_result['metadata']['reason'] ?? '';
        $raw_output = $decoded_result['metadata']['output']['raw'] ?? '';

        if (stripos($reason, 'Account Creation Ok') === false) {
            return [
                'success' => false,
                'message' => $reason ?: 'Account creation failed: ' . ($raw_output ?: 'Unknown error')
            ];
        }

        // Extract account details from raw output
        preg_match('/UserName:\s*(\S+)/', $raw_output, $usernameMatch);
        preg_match('/PassWord:\s*\(([^)]+)\)/', $raw_output, $passwordMatch);
        preg_match('/Domain:\s*(\S+)/', $raw_output, $domainMatch);

        $usernameCreated = $usernameMatch[1] ?? $username;
        $passwordCreated = $passwordMatch[1] ?? $password;
        $domainCreated = $domainMatch[1] ?? $domain;
        $ipAddress = $decoded_result['data']['ip'] ?? '';

        // Validate critical data was extracted
        if (empty($usernameCreated) || empty($domainCreated)) {
            return [
                'success' => false,
                'message' => 'Failed to extract account details from WHM response'
            ];
        }

        return [
            'success' => true,
            'username' => $usernameCreated,
            'password' => $passwordCreated,
            'domain' => $domainCreated,
            'ip' => $ipAddress
        ];
    }

    private function generateSecurePassword($length = 12){
        // Define character sets
        $uppercase = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $lowercase = 'abcdefghijklmnopqrstuvwxyz';
        $numbers   = '0123456789';
        $symbols   = '!@#$%^&*()-_=+<>?';

        // Combine all character sets
        $allChars = $uppercase . $lowercase . $numbers . $symbols;

        // Ensure password contains at least one of each type
        $password = '';
        $password .= $uppercase[random_int(0, strlen($uppercase) - 1)];
        $password .= $lowercase[random_int(0, strlen($lowercase) - 1)];
        $password .= $numbers[random_int(0, strlen($numbers) - 1)];
        $password .= $symbols[random_int(0, strlen($symbols) - 1)];

        // Fill the rest of the password length with random characters
        for ($i = strlen($password); $i < $length; $i++) {
            $password .= $allChars[random_int(0, strlen($allChars) - 1)];
        }

        // Shuffle to avoid predictable placement
        $password = str_shuffle($password);

        return $password;
    }

    private function sendHostingMessage($usernameCreated, $password, $domainCreated, $ipAddress, $userEmail, $clientName, $whmCreated){
        
        $whmInfo = "";

        if ($whmCreated === true){
            $whmInfo = "
            <p style='color:#333; line-height:1.6; margin-top:15px;'>
            <strong>Reseller Access Enabled:</strong><br>
            Your account has also been granted WHM reseller access.<br>
            WHM Login: <a href='https://{$this->whmHostname}:2087'>https://{$this->whmHostname}:2087</a>
            </p>
            ";
        }
    
        try {
            $mail = new PHPMailer(true);
            
            $mail->isSMTP();
            $mail->Host = $this->smtpHost;
            $mail->SMTPAuth = true;
            $mail->Username = $this->smtpUsername;
            $mail->Password = $this->smtpPassword;
            $mail->SMTPSecure = $this->smtpEncryption;
            $mail->Port = $this->smtpPort;

            $mail->setFrom('noreply@iruhost.com', 'Cpanel Details');

            $mail->addAddress($userEmail, $clientName);

            $mail->isHTML(true);
            $mail->Subject = 'Your cPanel Account Information';
            // Content
            $mail->Body    = "
            <div style='font-family: Arial, sans-serif; background-color: #f6f8fb; padding: 30px;'>
                <div style='max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.05); padding: 30px;'>
                    
                    <h2 style='color: #1a1a1a; text-align: center; margin-bottom: 20px;'>Welcome to IruHost</h2>
                    
                    <p style='color: #333;'>Dear <strong>{$clientName}</strong>,</p>
                    
                    <p style='color: #333; line-height: 1.6;'>
                    Your hosting account for <strong style='color:#0056b3;'>{$domainCreated}</strong> has been successfully set up.
                    You can now log in to your cPanel to manage your website, emails, and files using the details below:
                    </p>
                    
                    <table cellpadding='8' cellspacing='0' style='width:100%; border-collapse: collapse; margin: 20px 0;'>
                    <tr style='background-color:#f0f4ff;'>
                        <td style='width:35%; font-weight:bold; color:#333;'>Login URL:</td>
                        <td><a href='https://{$this->whmHostname}:2083' style='color:#007bff; text-decoration:none;'>https://{$this->whmHostname}:2083</a></td>
                    </tr>
                    <tr>
                        <td style='font-weight:bold; color:#333;'>Username:</td>
                        <td style='color:#555;'>{$usernameCreated}</td>
                    </tr>
                    <tr style='background-color:#f0f4ff;'>
                        <td style='font-weight:bold; color:#333;'>Password:</td>
                        <td style='color:#555;'>{$password}</td>
                    </tr>
                    </table>

                    <div>
                        $whmInfo
                    </div>

                    <p style='color:#333; line-height:1.6;'>
                    <em>Note:</em> If you registered a new domain, please allow up to <strong>72 hours</strong> for DNS propagation.
                    </p>
                    
                    <div style='text-align:center; margin-top:30px;'>
                    <a href='https://{$this->whmHostname}:2083' style='display:inline-block; background-color:#007bff; color:#fff; text-decoration:none; padding:12px 25px; border-radius:6px; font-weight:bold;'>Login to cPanel</a>
                    </div>

                    <p style='text-align:center; color:#777; font-size:13px; margin-top:30px;'>
                    Thank you for choosing <strong>IruHost</strong>.<br>
                    Need help? Contact us at <a href='mailto:contact@iruhost.com' style='color:#007bff;'>contact@iruhost.com</a>
                    </p>
                </div>
            </div>
            ";

            // Plain text version for email clients that don't support HTML
            $mail->AltBody = "Dear {$clientName},\n\n"
                        . "Your hosting account for {$domainCreated} has been successfully set up.\n\n"
                        . "Login URL: https://{$this->whmHostname}:2083\n"
                        . "Username: {$usernameCreated}\n"
                        . "Password: {$password}\n\n"
                        . "Note: If you registered a new domain, please allow up to 72 hours for DNS propagation.\n\n"
                        . "Thank you for choosing IruHost.\n"
                        . "Need help? Contact us at contact@iruhost.com";

            $mail->send();
            
            // Log success
            error_log("Hosting email sent successfully to: {$userEmail}");
            
            return true;

        } catch (Exception $e) {
            // Log the error for debugging
            error_log("Email sending failed: {$mail->ErrorInfo}");
            
            // Optionally return false or throw exception
            return false;
        }
    }

    private function SendTransactionMail($date){
        // Fetch transactions for the selected day
        $stmt = $this->pdo->prepare("SELECT * FROM transactions WHERE user_id = ? AND status = 'successful' AND created_at >= ? AND created_at < DATE_ADD(?, INTERVAL 1 DAY) ORDER BY created_at ASC");
        $stmt->execute([$this->userId, $date, $date]);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($rows)) {
            return false;
        }

        $userStmt = $this->pdo->prepare("SELECT * FROM users WHERE user_id = ?");
        $userStmt->execute([$this->userId]);

        $user = $userStmt->fetch(PDO::FETCH_ASSOC);

        $clientEmail = $user['email'];
        $clientName = $user['firstname'] . " " . $user['lastname'];

        // Calculate total
        $total = 0;

        // Build transaction table
        $table = "";

        foreach ($rows as $index => $row) {

            $amount = (float) $row['amount'];
            $total += $amount;

            $table .= "
                <tr>
                    <td>" . ($index + 1) . "</td>
                    <td>" . htmlspecialchars($row['product_name']) . "</td>
                    <td>" . htmlspecialchars($row['transaction_id']) . "</td>
                    <td>₦" . number_format($amount, 2) . "</td>
                </tr>
            ";
        }

        // Create statement document
        $statement = "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <title>Transaction Statement</title>
            <style>
                body {
                    font-family: Arial, sans-serif;
                    padding: 30px;
                    color: #333;
                }

                .paper {
                    max-width: 800px;
                    margin: auto;
                    padding: 30px;
                }

                h2 {
                    text-align: center;
                }

                table {
                    width: 100%;
                    border-collapse: collapse;
                    margin-top: 25px;
                }

                th, td {
                    border: 1px solid #ddd;
                    padding: 12px;
                    text-align: left;
                }

                th {
                    background: #f2f2f2;
                }

                .total {
                    text-align: right;
                    font-size: 18px;
                    font-weight: bold;
                    margin-top: 25px;
                }

                @media print {
                    @page {
                        size: A4;
                        margin: 15mm;
                    }
                }
            </style>
        </head>

        <body>
            <div class='paper'>
                <h2>TRANSACTION STATEMENT</h2>

                <p><strong>Date:</strong> " . htmlspecialchars($date) . "</p>

                <table>
                    <thead>
                        <tr>
                            <th>S/N</th>
                            <th>Transaction</th>
                            <th>Transaction ID</th>
                            <th>Amount Paid</th>
                        </tr>
                    </thead>

                    <tbody>
                        $table
                    </tbody>
                </table>

                <div class='total'>
                    Total Amount Paid: ₦" . number_format($total, 2) . "
                </div>
            </div>
        </body>
        </html>
        ";

        // Send email using SMTP
        $mail = new PHPMailer(true);

        try {

            $mail->isSMTP();

            $mail->Host       = $this->smtpHost;
            $mail->SMTPAuth   = true;
            $mail->Username   = $this->smtpUsername;
            $mail->Password   = $this->smtpPassword;
            $mail->SMTPSecure = $this->smtpEncryption;
            $mail->Port       = $this->smtpPort;

            $mail->setFrom('noreply@iruhost.com', 'Transaction Statement');

            // Recipient
            $mail->addAddress($clientEmail, $clientName);

            // Email content
            $mail->isHTML(true);

            $mail->Subject = "Transaction Statement - $date";

            $mail->Body = "
                <h3>Hello,</h3>

                <p>
                    Please find attached your transaction statement
                    for <strong>" . htmlspecialchars($date) . "</strong>.
                </p>

                <p>
                    The statement contains all your successful transactions
                    for the selected date and the total amount paid.
                </p>

                <p>
                    Thank you for using our service.
                </p>
            ";

            $mail->AltBody = "
                Hello,

                Please find attached your transaction statement
                for $date.

                Thank you for using our service.
            ";

            // Attach the statement
            $mail->addStringAttachment(
                $statement,
                "Transaction-Statement-$date.html",
                'base64',
                'text/html'
            );

            $mail->send();

            return true;

        } catch (Exception $e) {

            error_log("Transaction email error: " . $mail->ErrorInfo);

            return false;
        }
    }
    
    private function webApp($productName, $cartId, $domain, $amount){
        $productId = uniqid('prod_');
        $product = 'web app';
        $billing = '';
        $text = 'Manage';
        $url = "/manage-web?web=$productName";
        $expiryDate = '';

        $stmt = $this->pdo->prepare("INSERT INTO `products`(`user_id`, `product_id`, `product`, `product_name`, `billing`, `domain`, `url`, `text`, `expiry_date`) VALUES (?,?,?,?,?,?,?,?,?)");
        $result = $stmt->execute([$this->userId, $productId, $product, $productName, $billing, $domain, $url, $text, $expiryDate]);

        if ($result){
            $stmt = $this->pdo->prepare("DELETE FROM `cart` WHERE cart_id = ? AND user_id = ?");
            $stmt->execute([$cartId, $this->userId]);

            $getReferralId = $this->pdo->prepare("SELECT * FROM users WHERE user_id = ?");
            $getReferralId->execute([$this->userId]);

            if ($getReferralId->rowCount() < 1){
                return [
                    "status" => "error",
                    "message" => "User do not exist"
                ];
            }

            $rows = $getReferralId->fetch(PDO::FETCH_ASSOC);

            $referralCode = $rows['referred_by'];
            $this->bonus = $amount * $this->referralPercentage;

            if ($referralCode){
                $insertReferralHistory = $this->pdo->prepare("INSERT INTO `referral_bonus`(`user_id`, `referral_id`, `product`, `package`, `amount`, `bonus`) VALUES (?,?,?,?,?,?)");
                $insertReferralHistory->execute([$this->userId, $referralCode, $productName, $domain, $amount, $this->bonus]);
            }

            $this->bonus = $amount * 0.25;

            return [
                'status' => 'success',
                'message' => 'Web Created',
                'bonus' => $this->bonus
            ];
        }

        return [
            'status' => 'error',
            'message' => 'Unknown error occurred'
        ];
    }

    private function topUp($amount){

        $stmt = $this->pdo->prepare("SELECT * FROM `account_balance` WHERE user_id = ?");
        $stmt->execute([$this->userId]);

        if ($stmt->rowCount() > 0){
            $row = $stmt->fetch();

            $newAmount = $row['balance'] + $amount;

            $stmt = $this->pdo->prepare("UPDATE `account_balance` SET `balance`=? WHERE user_id = ?");
            $stmt->execute([$newAmount, $this->userId]);

            echo json_encode([
                'status' => 'successful',
                'message' => 'Top up successful'
            ]);
        }
    }

    public function autoCpanelLogin(){
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
            return;
        }

        $data = json_decode(file_get_contents("php://input"), true);
        $productId = $data['productId'];

        $getProduct = $this->pdo->prepare("SELECT * FROM products WHERE product_id = ?");
        $getProduct->execute([$productId]);

        if ($getProduct->rowCount() > 0){
            $productRow = $getProduct->fetch();
        } else {
            echo json_encode(['success' => false, 'message' => 'Product not found']);
            return;
        }

        $cpanelUser = $productRow['url'];
        $serverHostname = "server.iruhost.com";
        
        // WHM API credentials (store these securely, preferably in environment variables)
        $whmUsername = $this->whmUsername; // Generate this from WHM
        $whmApiToken = $this->whmApiToken; // Generate this from WHM

        // Create auto-login session using WHM API
        $apiUrl = "https://{$serverHostname}:2087/json-api/create_user_session";
        
        $postData = [
            'api.version' => 1,
            'user' => $cpanelUser,
            'service' => 'cpaneld'
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $apiUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: whm {$whmUsername}:{$whmApiToken}"
        ]);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); // Set to true in production with proper SSL

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode == 200) {
            $result = json_decode($response, true);
            
            if (isset($result['data']['url'])) {
                $loginUrl = $result['data']['url'];
                echo json_encode(['success' => true, 'url' => $loginUrl]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to generate login URL']);
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'API request failed']);
        }
    }

    public function createCpanelEmail( $cpanelUsername, $domain, $mailboxPassword, $mailbox, $quota = 1024) {
        $url = "https://{$this->whmHostname}:2087/json-api/cpanel";

        $data = [
            // WHM API 1
            'api.version' => 1,

            // Identify the customer's cPanel account
            'cpanel_jsonapi_user' => strtolower($cpanelUsername),
            'cpanel_jsonapi_apiversion' => 3,
            'cpanel_jsonapi_module' => 'Email',
            'cpanel_jsonapi_func' => 'add_pop',

            // Mailbox details
            'email' => $mailbox,
            'domain' => $domain,
            'password' => $mailboxPassword,
            'quota' => $quota,
            'send_welcome_email' => 0
        ];

        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($data),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                "Authorization: whm {$this->whmUsername}:{$this->whmApiToken}"
            ],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_TIMEOUT => 30
        ]);

        $response = curl_exec($ch);

        if (curl_errno($ch)) {
            $error = curl_error($ch);
            curl_close($ch);

            return [
                'success' => false,
                'message' => $error
            ];
        }

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        $result = json_decode($response, true);

        if (!is_array($result)) {
            return [
                'success' => false,
                'message' => 'Invalid response from WHM server'
            ];
        }

        /*
        * Check WHM API response
        */
        if (
            $httpCode !== 200 ||
            (int) ($result['metadata']['result'] ?? 0) !== 1
        ) {
            return [
                'success' => false,
                'message' => $result['metadata']['reason'] ??
                            'WHM API request failed'
            ];
        }

        /*
        * Check the underlying cPanel UAPI response
        */
        $uapiResult = $result['data']['result'] ?? null;

        if (
            !is_array($uapiResult) ||
            (int) ($uapiResult['status'] ?? 0) !== 1
        ) {
            return [
                'success' => false,
                'message' => $uapiResult['errors'][0] ??
                            'Unable to create email account'
            ];
        }

        return [
            'success' => true,
            'message' => 'Email account created successfully',
            'email' => $mailbox . '@' . $domain
        ];
    }

    private function sendEmailHostingMessage($emailCreated, $mailboxPassword, $domainCreated, $userEmail, $clientName) {

        try {

            $mail = new PHPMailer(true);

            $mail->isSMTP();
            $mail->Host = $this->smtpHost;
            $mail->SMTPAuth = true;
            $mail->Username = $this->smtpUsername;
            $mail->Password = $this->smtpPassword;
            $mail->SMTPSecure = $this->smtpEncryption;
            $mail->Port = $this->smtpPort;

            $mail->setFrom('noreply@iruhost.com', 'IruHost Email Hosting');

            $mail->addAddress($userEmail, $clientName);

            $mail->isHTML(true);
            $mail->Subject = 'Your Business Email Account is Ready';

            $webmailUrl = "https://{$this->whmHostname}:2096";

            $mail->Body = "
            <div style='font-family: Arial, sans-serif; background-color: #f6f8fb; padding: 30px;'>
                <div style='max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.05); padding: 30px;'>

                    <h2 style='color: #1a1a1a; text-align: center; margin-bottom: 20px;'>
                        Your Business Email is Ready
                    </h2>

                    <p style='color: #333;'>
                        Dear <strong>{$clientName}</strong>,
                    </p>

                    <p style='color: #333; line-height: 1.6;'>
                        Your business email account for
                        <strong style='color:#0056b3;'>{$domainCreated}</strong>
                        has been successfully created.
                        You can now access your mailbox using the details below:
                    </p>

                    <table cellpadding='8' cellspacing='0' style='width:100%; border-collapse: collapse; margin: 20px 0;'>

                        <tr style='background-color:#f0f4ff;'>
                            <td style='width:35%; font-weight:bold; color:#333;'>
                                Webmail URL:
                            </td>
                            <td>
                                <a href='{$webmailUrl}' style='color:#007bff; text-decoration:none;'>
                                    {$webmailUrl}
                                </a>
                            </td>
                        </tr>

                        <tr>
                            <td style='font-weight:bold; color:#333;'>
                                Email Address:
                            </td>
                            <td style='color:#555;'>
                                {$emailCreated}
                            </td>
                        </tr>

                        <tr style='background-color:#f0f4ff;'>
                            <td style='font-weight:bold; color:#333;'>
                                Password:
                            </td>
                            <td style='color:#555;'>
                                {$mailboxPassword}
                            </td>
                        </tr>

                    </table>

                    <p style='color:#333; line-height:1.6;'>
                        You can use these details to log in to Webmail and manage your business emails.
                    </p>

                    <p style='color:#333; line-height:1.6;'>
                        <strong>Important:</strong> If your domain is registered with another provider,
                        ensure that the required DNS records are configured to point your email service to IruHost.
                    </p>

                    <div style='text-align:center; margin-top:30px;'>
                        <a href='{$webmailUrl}' style='display:inline-block; background-color:#007bff; color:#fff; text-decoration:none; padding:12px 25px; border-radius:6px; font-weight:bold;'>
                            Access Your Webmail
                        </a>
                    </div>

                    <p style='text-align:center; color:#777; font-size:13px; margin-top:30px;'>
                        Thank you for choosing <strong>IruHost</strong>.<br>
                        Need help? Contact us at
                        <a href='mailto:contact@iruhost.com' style='color:#007bff;'>
                            contact@iruhost.com
                        </a>
                    </p>

                </div>
            </div>
            ";

            $mail->AltBody = "Dear {$clientName},\n\n"
                        . "Your business email account has been successfully created.\n\n"
                        . "Email Address: {$emailCreated}\n"
                        . "Password: {$mailboxPassword}\n"
                        . "Webmail URL: {$webmailUrl}\n\n"
                        . "If your domain is registered elsewhere, configure the required DNS records to point your email service to IruHost.\n\n"
                        . "Thank you for choosing IruHost.\n"
                        . "Need help? Contact us at contact@iruhost.com";

            $mail->send();

            error_log("Email hosting notification sent successfully to: {$userEmail}");

            return true;

        } catch (Exception $e) {

            error_log("Email hosting notification failed: {$mail->ErrorInfo}");

            return false;
        }
    }
}