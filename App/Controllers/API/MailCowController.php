<?php

namespace App\Controllers\API;

use Dotenv\Dotenv;
use App\Core\DB;
use Exception;
use PDO;

class MailCowController
{
    protected $encryptionKey;
    protected $encryptionIV;
    protected $mailcowApi;
    protected $mailCowUrl;
    protected $userId;
    protected $pdo;

    protected $smtpPassword;
    protected $smtpUsername;
    protected $smtpHost;
    protected $smtpPort;
    protected $smtpEncryption;

    protected $whmUsername;
    protected $whmApiToken;
    protected $whmHostname;

    public function __construct(){

        $dotenv = Dotenv::createImmutable(__DIR__ . '/../../../');
        $dotenv->load();

        if (!isset($_ENV['ENOM_USER_ID'])) {
            die("Dotenv failed to load. Path: " . __DIR__ . '/../../../');
        }

        $this->mailcowApi = $_ENV['MAIL_COW_READ_WRITE_API'] ?? null;
        $this->mailCowUrl = 'https://mailcow.iruhost.com';
        $this->userId = $_SESSION['user']['user_id'] ?? $_SESSION['guest']['id'] ?? null;
        $this->pdo = DB::connection();
        $this->encryptionKey = hash('sha256', $_ENV['ENCRYPTION_KEY']);
        $this->encryptionIV = substr(hash('sha256', $_ENV['ENCRYPTION_IV']), 0, 16);

        $this->smtpHost = $_ENV['SMTP_HOST'] ?? null;
        $this->smtpPort = $_ENV['SMTP_PORT'] ?? null;
        $this->smtpUsername = $_ENV['SMTP_USERNAME'] ?? null;
        $this->smtpPassword = $_ENV['SMTP_PASSWORD'] ?? null;
        $this->smtpEncryption = $_ENV['SMTP_ENCRYPTION'] ?? null;

        $this->whmUsername = $_ENV['WHM_USERNAME'] ?? null;
        $this->whmApiToken = $_ENV['WHM_API_TOKEN'] ?? null;
        $this->whmHostname = $_ENV['WHM_HOST'] ?? null;
    }

    
    public function CreateEmailAccount() {

        $data = json_decode(file_get_contents("php://input"), true);

        $mailbox  = trim($data['mailbox'] ?? '');
        $domain    = trim($data['domain'] ?? '');
        $password  = $data['password'] ?? '';
        $productId = $data['id'] ?? '';
        $quota    = $data['quota'] ?? 1024;

        $email = $this->pdo->prepare("SELECT * FROM products WHERE user_id = ? AND product_id = ?");
        $email->execute([$this->userId, $productId]);
        $product = $email->fetch();

        if ($product['product'] !== 'email') {
            echo json_encode([
                'status' => 'error',
                'message' => 'Invalid product type'
            ]);
            return;
        }

        $emails = $this->pdo->prepare("SELECT * FROM iruap_professional_mails WHERE user_id = ? AND product_id = ?");
        $emails->execute([$this->userId, $productId]);

        $data = $emails->fetchAll(PDO::FETCH_ASSOC);

        // if ($product['product_name'] === "email_basic" && count($data) > 1) {
        //     echo json_encode([
        //         'status' => 'error',
        //         'message' => 'You have reached the maximum number of email accounts for this product.'
        //     ]);
        //     return;
        // } 
        
        // if ($product['product_name'] === "email_professional" && count($data) > 5) {
        //     echo json_encode([
        //         'status' => 'error',
        //         'message' => 'You have reached the maximum number of email accounts for this product.'
        //     ]);
        //     return;
        // }
        
        // if ($product['product_name'] === "email_premium" && count($data) > 10) {
        //     echo json_encode([
        //         'status' => 'error',
        //         'message' => 'You have reached the maximum number of email accounts for this product.'
        //     ]);
        //     return;
        // }

        $hosting = $this->pdo->prepare("SELECT * FROM hosting WHERE user_id = ? AND product_id = ?");
        $hosting->execute([$this->userId, $productId]);
        $hostingDetails = $hosting->fetch();

        if (!$hostingDetails) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Product not found or does not belong to the user'
            ]);
            return;
        }

        $username = $hostingDetails['username']; 

        $url = "https://{$this->whmHostname}:2087/json-api/cpanel";

        $data = [
            // WHM API 1
            'api.version' => 1,

            // Identify the customer's cPanel account
            'cpanel_jsonapi_user' => strtolower($username),
            'cpanel_jsonapi_apiversion' => 3,
            'cpanel_jsonapi_module' => 'Email',
            'cpanel_jsonapi_func' => 'add_pop',

            // Mailbox details
            'email' => $mailbox,
            'domain' => $domain,
            'password' => $password,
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

            echo json_encode([
                'status' => "error",
                'message' => $error
            ]);
            return;
        }

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        $result = json_decode($response, true);

        if (!is_array($result)) {
            echo json_encode([
                'status' => "error",
                'message' => 'Invalid response from WHM server'
            ]);
            return;
        }

        /*
        * Check HTTP response
        */
        if ($httpCode !== 200) {
            echo json_encode([
                'status' => 'error',
                'message' => 'WHM HTTP request failed',
                'http_code' => $httpCode
            ]);
            return;
        }

        /*
        * Check the cPanel UAPI response
        */
        $uapiResult = $result['result'] ?? null;

        if (
            !is_array($uapiResult) ||
            (int) ($uapiResult['status'] ?? 0) !== 1
        ) {
            echo json_encode([
                'status' => 'error',
                'message' => $uapiResult['errors'][0] ??
                            'Unable to create email account'
            ]);
            return;
        }

        $emailId = uniqid('email_', true);

        $createMailDatabase = $this->pdo->prepare("INSERT INTO `iruap_professional_mails` (`user_id`, `product_id`, `email_id`, `mailbox`, `domain`, `password`) VALUES (?, ?, ?, ?, ?, ?)");
        $createMailDatabase->execute([$this->userId, $productId, $emailId, $mailbox, $domain, $password]);

        if ($createMailDatabase->rowCount() === 0) {
            echo json_encode([
                'status' => "error",
                'message' => 'Failed to save email account to database'
            ]);
            return;
        }

        echo json_encode([
            'status' => "success",
            'message' => 'Email account created successfully',
            'email' => $mailbox . '@' . $domain
        ]);
    }


    public function FetchEmailAccount(){
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            echo json_encode([
                'status' => 'error',
                'message' => 'Invalid request method'
            ]);
            return;
        }

        if (!isset($_SESSION['user'])) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Invalid user'
            ]);
            return;
        }

        $domain = $_GET['domain'] ?? null;
        $productId = $_GET['productId'] ?? null;

        if (!$domain) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Domain is required'
            ]);
            return;
        }

        $hosting = $this->pdo->prepare("SELECT * FROM hosting WHERE user_id = ? AND product_id = ?");
        $hosting->execute([$this->userId, $productId]);
        $hostingDetails = $hosting->fetch();

        if (!$hostingDetails) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Product not found or does not belong to the user'
            ]);
            return;
        }

        $username = $hostingDetails['username']; 

        $mailboxes = $this->getMailboxesByDomain($domain, $username);

        $theMail = [];

        foreach ($mailboxes['mailboxes'] as $mailbox) {
            $theMail[] = $mailbox["email"];
        }

        echo json_encode([
            'status' => 'success',
            'mails' => $theMail,
            'message' => "emails retrieved successfully"
        ]);
    }

    public function DeleteEmailAccount()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode([
                'status' => 'error',
                'message' => 'Invalid request method'
            ]);
            return;
        }

        if (!isset($_SESSION['user'])) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Invalid user'
            ]);
            return;
        }

        $data = json_decode(file_get_contents("php://input"), true);

        $mailbox = $data['mailbox'] ?? '';
        $productId = $data['productId'] ?? '';

        if (empty($mailbox) || empty($productId)) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Mailbox and product ID are required'
            ]);
            return;
        }

        $getMail = $this->pdo->prepare("SELECT * FROM hosting WHERE user_id = ? AND product_id = ?");
        $getMail->execute([$this->userId, $productId]);
        $mail = $getMail->fetch();

        if (!$mail ) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Email account not found'
            ]);
            return;
        }

        $checkProduct = $this->pdo->prepare("SELECT product FROM products WHERE user_id = ? AND product_id = ?");
        $checkProduct->execute([$this->userId, $productId]);
        $product = $checkProduct->fetch();

        if (!$product || $product['product'] !== 'email') {
            echo json_encode([
                'status' => 'error',
                'message' => 'Invalid email product'
            ]);
            return;
        }

        $domain = $mail['domain'];
        $username = $mail['username'];

        $url = "https://{$this->whmHostname}:2087/json-api/cpanel";

        $data = [
            'api.version' => 1,

            'cpanel_jsonapi_user' => strtolower($username),
            'cpanel_jsonapi_apiversion' => 3,
            'cpanel_jsonapi_module' => 'Email',
            'cpanel_jsonapi_func' => 'delete_pop',

            'email' => $mailbox,
            'domain' => $domain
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

            echo json_encode([
                'status' => 'error',
                'message' => $error
            ]);
            return;
        }

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        $result = json_decode($response, true);

        if (!is_array($result)) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Invalid response from WHM server'
            ]);
            return;
        }

        if ($httpCode !== 200) {
            echo json_encode([
                'status' => 'error',
                'message' => 'WHM HTTP request failed',
                'http_code' => $httpCode
            ]);
            return;
        }

        $uapiResult = $result['result'] ?? null;

        if (
            !is_array($uapiResult) ||
            (int) ($uapiResult['status'] ?? 0) !== 1
        ) {
            echo json_encode([
                'status' => 'error',
                'message' => $uapiResult['errors'][0] ??
                            'Unable to delete email account'
            ]);
            return;
        }

        $getMailDatabase = $this->pdo->prepare("SELECT * FROM `iruap_professional_mails` WHERE user_id = ? AND product_id = ?");
        $getMailDatabase->execute([$this->userId, $productId]);

        if ($getMailDatabase->rowCount() < 1) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Email account not found in database'
            ]);
            return;
        }

        $deleteMailDatabase = $this->pdo->prepare("DELETE FROM `iruap_professional_mails` WHERE product_id = ? AND mailbox = ?");
        $deleteMailDatabase->execute([$productId, $mailbox]);

        if (!$deleteMailDatabase) {
            echo json_encode([
                'status' => 'error',
                'message' => 'Failed to delete email account from database'
            ]);
            return;
        }

        echo json_encode([
            'status' => 'success',
            'message' => 'Email account deleted successfully',
            'email' => $mailbox . '@' . $domain
        ]);
    }
    
    private function getMailboxesByDomain(string $domain, string $username): array
    {
        $url = "https://{$this->whmHostname}:2087/json-api/cpanel";
        
        $data = [
            'api.version' => 1,

            'cpanel_jsonapi_user' => strtolower($username),
            'cpanel_jsonapi_apiversion' => 3,
            'cpanel_jsonapi_module' => 'Email',
            'cpanel_jsonapi_func' => 'list_pops'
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
                'status' => 'error',
                'message' => $error
            ];
        }

        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        curl_close($ch);

        $result = json_decode($response, true);

        if (!is_array($result)) {
            return [
                'status' => 'error',
                'message' => 'Invalid response from WHM server'
            ];
        }

        /*
        * Check HTTP response
        */
        if ($httpCode !== 200) {
            return [
                'status' => 'error',
                'message' => 'WHM HTTP request failed',
                'http_code' => $httpCode
            ];
        }

        /*
        * Check cPanel UAPI response
        */
        $uapiResult = $result['result'] ?? null;

        if (
            !is_array($uapiResult) ||
            (int) ($uapiResult['status'] ?? 0) !== 1
        ) {
            return [
                'status' => 'error',
                'message' => $uapiResult['errors'][0] ?? 
                            'Unable to retrieve email accounts'
            ];
        }

        /*
        * Get email accounts
        */
        $mailboxes = $uapiResult['data'] ?? [];

        return [
            'status' => 'success',
            'mailboxes' => $mailboxes,
            'debug' => [
                'requested_domain' => $domain,
                'raw_data' => $uapiResult['data'] ?? null
            ]
        ];
    }


    private function deleteMailCowMailbox(string $mailbox): array
    {
        $mailCowUrl = $this->mailCowUrl;
        $apiKey = $this->mailcowApi;

        $payload = [
            'items' => [
                $mailbox
            ]
        ];

        $ch = curl_init(
            rtrim($mailCowUrl, '/') . '/api/v1/delete/mailbox'
        );

        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'X-API-Key: ' . $apiKey
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30
        ]);

        $response = curl_exec($ch);

        if ($response === false) {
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

        return [
            'success' => true,
            'http_code' => $httpCode,
            'response' => $result
        ];
    }
}