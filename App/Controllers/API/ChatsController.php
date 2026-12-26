<?php

namespace App\Controllers\API;

use PDO;
use App\Core\DB;
use Dotenv\Dotenv;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use Resend;

class ChatsController{

    protected $userId;
    protected $pdo;
    protected $smtpPassword;
    protected $smtpUsername;
    protected $smtpHost;
    protected $smtpPort;
    protected $smtpEncryption;

    public function __construct()
    {
        $dotenv = Dotenv::createImmutable(__DIR__ . '/../../../');
        $dotenv->load();
        $this->pdo = DB::connection();
        $this->userId = $_SESSION['user']['user_id'] ?? $_SESSION['guest']['id'] ?? null;
        
        $this->smtpHost = $_ENV['SMTP_HOST'] ?? null;
        $this->smtpPort = $_ENV['SMTP_PORT'] ?? null;
        $this->smtpUsername = $_ENV['SMTP_USERNAME'] ?? null;
        $this->smtpPassword = $_ENV['SMTP_PASSWORD'] ?? null;
        $this->smtpEncryption = $_ENV['SMTP_ENCRYPTION'] ?? null;
    }

    public function CreateChatUser(){
        if (!isset($_SESSION['user']['user_id'])){

            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
                return;
            }
            
            $data = json_decode(file_get_contents("php://input"), true);

            $email = $data['email'];
            $fullname = $data['fullname'];

            if (empty($email) || empty($fullname)){
                echo json_encode(['status' => 'error', 'message' => 'All field required']);
                return;
            }

            if (!preg_match('/^[a-zA-Z|| ]+$/', $fullname)){
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Invalid name'
                ]);
                return;
            }

            if (!filter_var( $email, FILTER_VALIDATE_EMAIL)){
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Invalid email address'
                ]);
                return;
            }

            $stmt = $this->pdo->prepare("SELECT * FROM chats_reg WHERE email = ?");
            $stmt->execute([$email]);

            if ($stmt->rowCount() > 0){
                echo json_encode([
                    'status' => 'success',
                    'user' => $fullname
                ]);
                return;
            }

            $stmt = $this->pdo->prepare("INSERT INTO `chats_reg`(`user_id`, `email`, `fullname`) VALUES (?,?,?)");
            $stmt->execute([$this->userId, $email, $fullname]);

            echo json_encode([
                'status' => 'success',
                'user' => $fullname
            ]);
        }
    }

    public function addChat(){
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
            return;
        }
        
        $message = htmlspecialchars($_POST['message'] ?? '', ENT_QUOTES, 'UTF-8');
        $image = '';

        if (empty($_FILES['image']['name'] ?? '') && empty($message)) {
            return;
        }

        if (isset($_FILES['image']) && !empty($_FILES['image']['name'])) {
            $uploadDir = __DIR__ . "../../../../public/uploads/";
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            $filename   = time() . "_" . basename($_FILES['image']['name']);
            $targetFile = $uploadDir . $filename;

            if (move_uploaded_file($_FILES['image']['tmp_name'], $targetFile)) {
                $image = $filename;
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Image upload failed']);
                return;
            }
        }
            
        try{
            $recieverId = 'admin';

            $stmt = $this->pdo->prepare("INSERT INTO `chats`(`user_id`, `reciever_id`, `message`, `status`, `image`) VALUES (?,?,?,?,?)");
            $result = $stmt->execute([$this->userId, $recieverId, $message, 'new', $image]);

            if ($result){
                echo json_encode([
                    'status'  => 'success',
                    'message' => 'message recieved'
                ]);

                $this->sentChatMessage($message);
            }
        }catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
            return;
        }
    }

    public function getChats(){
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
            return;
        }
        
        $stmt = $this->pdo->prepare("SELECT * FROM chats WHERE user_id = ? OR reciever_id = ? ORDER BY id");
        $stmt->execute([$this->userId, $this->userId]);

        if ($stmt->rowCount() > 0){
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            //print_r($rows);

            echo json_encode([
                'status' => 'success',
                'message' => $rows
            ]);
        }
    }

    private function sentChatMessage($message){
       $subject = "New Message From Chatbox";
        

        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host = $this->smtpHost; // your SMTP server
            $mail->SMTPAuth = true;
            $mail->Username = $this->smtpUsername; // SMTP username
            $mail->Password = $this->smtpPassword;   // SMTP password
            $mail->SMTPSecure = $this->smtpEncryption; // or ENCRYPTION_SMTPS
            $mail->Port = $this->smtpPort; // 465 for SSL

            $mail->setFrom('noreply@iruhost.com', 'IruHost');
            $mail->addAddress("osemensilas@gmail.com", "Osemen Silas");

            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = "
                <div style='font-family: Arial, sans-serif; background-color: #f6f8fb; padding: 30px;'>
                    $message
                </div>
            ";

            if ($mail->send()){
                
            } else {
                
            }
        } catch (Exception $e) {
            
        }
    }

    public function getSupportMessages(){
        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
            return;
        }

        $ticketId = $_GET['ticket_id'] ?? null;

        $stmtTickets = $this->pdo->prepare("SELECT * FROM `support_chats` WHERE ticket_id = ?");
        $result = $stmtTickets->execute([$ticketId]);

        if (!$result){
            echo json_encode([
                'status' => 'error',
                'message' => 'no message found'
            ]);
            return;
        }

        $rows = [];

        if ($stmtTickets->rowCount() > 0){
            $rows = $stmtTickets->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode([
                'status' => 'success',
                'message' => $rows
            ]);
        }
    }

    public function PostSupportReply(){
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['status' => 'error', 'message' => 'Invalid request method']);
            return;
        }

        $ticketId = htmlspecialchars($_POST['ticket_id'] ?? '', ENT_QUOTES, 'UTF-8');;
        $message = htmlspecialchars($_POST['message'] ?? '', ENT_QUOTES, 'UTF-8');
        $image = '';

        if (empty($ticketId) || empty($message)){
            echo json_encode([
                'status' => 'error',
                'message' => 'All field required'
            ]);
            return;
        }

        if (isset($_FILES['image']) && !empty($_FILES['image']['name'])) {
            $uploadDir = __DIR__ . "../../../../public/uploads/";

            $filename   = time() . "_" . basename($_FILES['image']['name']);
            $targetFile = $uploadDir . $filename;

            if (move_uploaded_file($_FILES['image']['tmp_name'], $targetFile)) {
                $image = $filename;
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Image upload failed']);
                return;
            }
        }

        $userStmt = $this->pdo->prepare("SELECT * FROM `users` WHERE user_id = ?");
        $userStmt->execute([$this->userId]);

        if ($userStmt->rowCount() === 0){
            echo json_encode([
                'status' => 'error',
                'message' => 'User not found'
            ]);
            return;
        }

        $userRow = $userStmt->fetch(PDO::FETCH_ASSOC);
        $name = $userRow['firstname'] . " " . $userRow['lastname'] ?? 'User';
        $email = $userRow['email'] ?? '';

        $parts = preg_split('/\s+/', trim($name));

        $avatar = strtoupper(
            substr($parts[0], 0, 1) . 
            (isset($parts[1]) ? substr($parts[1], 0, 1) : '')
        );

        $stmtTickets = $this->pdo->prepare("INSERT INTO `support_chats`(`ticket_id`, `sender_id`, `sender`, `reciever_id`, `message`, `status`, `image`, `avatar`) VALUES (?,?,?,?,?,?,?,?)");
        $result = $stmtTickets->execute([$ticketId, $this->userId, $name, 'admin', $message, 'not opened', $image, $avatar]);

        if (!$result){
            echo json_encode([
                'status' => 'error',
                'message' => 'no message found'
            ]);
            return;
        }

        $this->sendEmail($message, $email, $name);

        echo json_encode([
            'status' => 'success',
            'message' => 'message sent'
        ]);
    }

   
    private function sendEmail($message, $email, $name){

        $subject = "Support Ticket Message";

        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host = $this->smtpHost;
            $mail->SMTPAuth = true;
            $mail->Username = $this->smtpUsername;
            $mail->Password = $this->smtpPassword;
            $mail->SMTPSecure = $this->smtpEncryption;
            $mail->Port = $this->smtpPort;

            $mail->setFrom('noreply@iruhost.com', 'IruHost');
            $mail->addAddress($email, $name);
            $mail->addAddress('osemensilas@gmail.com');

            $mail->isHTML(true);
            $mail->Subject = $subject;

            $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
            $safeMessage = nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));

            $mail->Body = "
                <div style='font-family: Arial, sans-serif; background-color: #f6f8fb; padding: 30px;'>
                    <div style='max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.05); padding: 30px;'>

                        <h2 style='color: #1a1a1a; text-align: center; margin-bottom: 20px;'>
                            Support Ticket Received
                        </h2>

                        <p style='color: #333; line-height: 1.6;'>
                            Hello {$safeName},
                        </p>

                        <p style='color: #333; line-height: 1.6;'>
                            Your support ticket message has been successfully received.
                            Our support team will review it and get back to you as soon as possible.
                        </p>

                        <div style='background: #f6f8fb; padding: 15px; border-radius: 6px; margin-top: 20px;'>
                            <p style='color: #333; line-height: 1.6; margin: 0;'>
                                <strong>Your message:</strong>
                            </p>
                            <p style='color: #333; line-height: 1.6; margin-bottom: 0;'>
                                {$safeMessage}
                            </p>
                        </div>

                        <p style='color: #333; line-height: 1.6; margin-top: 25px;'>
                            Best regards,<br>
                            The IruHost Team
                        </p>

                        <div style='text-align: center; color: #777; font-size: 13px; margin-top: 30px;'>
                            Thank you for choosing <strong>IruHost</strong>.<br>
                            Need help? Contact us at
                            <a href='mailto:support@iruhost.com' style='color: #007bff;'>
                                support@iruhost.com
                            </a>

                            <div style='margin-top: 20px;'>
                                <img src='https://iruhost.com/logo.png'
                                    alt='IruHost Logo'
                                    style='display: block; margin: 20px auto; width: 60px; height: 60px; object-fit: contain;'>
                            </div>
                        </div>

                    </div>
                </div>
            ";

            $mail->AltBody = "Hello {$name},\n\nYour support ticket message has been received. Our support team will get back to you as soon as possible.\n\nYour message:\n{$message}\n\nBest regards,\nThe IruHost Team";

            $mail->send();

        } catch (Exception $err) {
            error_log("Email sending failed: " . $err->getMessage());
        }
    }

}