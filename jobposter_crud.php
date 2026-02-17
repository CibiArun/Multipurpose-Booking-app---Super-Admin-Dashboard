<?php
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, PATCH, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

function generateUUID() {
    return sprintf(
        '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff), mt_rand(0, 0xffff),
        mt_rand(0, 0xffff),
        mt_rand(0, 0x0fff) | 0x4000,
        mt_rand(0, 0x3fff) | 0x8000,
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
    );
}

switch ($method) {
    case 'GET':
        if (isset($_GET['Jobposter_guid'])) {
            $guid = $conn->real_escape_string($_GET['Jobposter_guid']);
            $sql = "SELECT * FROM jobposter_crud WHERE Jobposter_guid = '$guid' AND Isdeleted = 0";
        } else {
            $sql = "SELECT * FROM jobposter_crud ORDER BY id DESC";
        }
        $result = $conn->query($sql);
        $rows = [];
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
        echo json_encode(["status" => "success", "data" => $rows]);
        break;

    case 'POST':
        try {
            $isUpdate = isset($_POST['todo']) && $_POST['todo'] === 'update';

            $Jobposter_guid = $_POST['Jobposter_guid'] ?? generateUUID();
            $userName = $_POST['userName'] ?? '';
            $email = $_POST['Email'] ?? '';
            $phone = $_POST['Phone'] ?? '';
            $password = $_POST['password'] ?? '';
            $companyName = $_POST['companyName'] ?? '';
            $companyEmail = $_POST['companyEmail'] ?? null;
            $companyPhone = $_POST['companyPhone'] ?? null;
            $gstno = $_POST['gstno'] ?? null;
            $companyAddress = $_POST['companyAddress'] ?? null;
            $city_id = $_POST['city_id'] ?? null;
            $state_id = $_POST['state_id'] ?? null;
            $domain = $_POST['domain'] ?? null;
            $FoundedIn = $_POST['FoundedIn'] ?? null;
            $website = $_POST['website'] ?? null;

            if (empty($userName) || empty($email) || empty($companyName)) {
                throw new Exception("userName, Email, and companyName are required");
            }

            if (!empty($password)) {
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            } elseif ($isUpdate) {
                $stmt = $conn->prepare("SELECT password FROM jobposter_crud WHERE Jobposter_guid = ?");
                $stmt->bind_param("s", $Jobposter_guid);
                $stmt->execute();
                $res = $stmt->get_result()->fetch_assoc();
                $hashedPassword = $res['password'];
            } else {
                throw new Exception("Password is required");
            }

            $imagePath = null;
            if (!empty($_FILES['avatar']['name'])) {
                $file = $_FILES['avatar'];
                $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
                $fileType = mime_content_type($file['tmp_name']);
                if (!in_array($fileType, $allowedTypes)) {
                    throw new Exception("Only JPG, PNG, and GIF images are allowed");
                }

                if ($file['size'] > 2 * 1024 * 1024) {
                    throw new Exception("Image exceeds 2MB size limit");
                }

                $uploadDir = 'uploads/jobposters/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }

                $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
                $fileName = 'jobposter_' . uniqid() . '.' . $ext;
                $targetPath = $uploadDir . $fileName;

                if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
                    throw new Exception("Failed to save uploaded image");
                }

                $imagePath = $targetPath;
            }

            $isActive = 1;
            $isDeleted = 0;

            if ($isUpdate) {
                $query = "UPDATE jobposter_crud SET userName=?, Email=?, Phone=?, password=?, companyName=?, companyEmail=?, companyPhone=?, gstno=?, companyAddress=?, city_id=?, state_id=?, domain=?, FoundedIn=?, website=?, profileimg_url=?, modified_On=NOW() WHERE Jobposter_guid=?";
                $stmt = $conn->prepare($query);
                $stmt->bind_param("sssssssssiiissss", $userName, $email, $phone, $hashedPassword, $companyName, $companyEmail, $companyPhone, $gstno, $companyAddress, $city_id, $state_id, $domain, $FoundedIn, $website, $imagePath, $Jobposter_guid);
            } else {
                $query = "INSERT INTO jobposter_crud (Jobposter_guid, userName, Email, Phone, password, companyName, companyEmail, companyPhone, gstno, companyAddress, city_id, state_id, domain, FoundedIn, website, profileimg_url, created_On, IsActive, Isdeleted, isVerified) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, 0)";
                $stmt = $conn->prepare($query);
                $stmt->bind_param("sssssssssiissssssi", $Jobposter_guid, $userName, $email, $phone, $hashedPassword, $companyName, $companyEmail, $companyPhone, $gstno, $companyAddress, $city_id, $state_id, $domain, $FoundedIn, $website, $imagePath, $isActive, $isDeleted);
            }

            if (!$stmt->execute()) {
                throw new Exception("Database error: " . $stmt->error);
            }

            echo json_encode([
                'success' => true,
                'message' => $isUpdate ? 'Jobposter updated successfully' : 'Jobposter created successfully',
                'Jobposter_guid' => $Jobposter_guid,
                'profileimg_url' => $imagePath
            ]);
        } catch (Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        break;

    case 'DELETE':
        if (!isset($_GET['Jobposter_guid'])) {
            echo json_encode(["status" => "error", "message" => "Jobposter_guid is required"]);
            exit;
        }
        $guid = $conn->real_escape_string($_GET['Jobposter_guid']);
        $sql = "DELETE FROM jobposter_crud WHERE Jobposter_guid = '$guid'";
        if ($conn->query($sql)) {
            echo json_encode(["status" => "success", "message" => "Jobposter deleted"]);
        } else {
            echo json_encode(["status" => "error", "message" => $conn->error]);
        }
        break;

    case 'PATCH':
        $input = file_get_contents("php://input");
        $data = json_decode($input, true);

        if (!isset($_GET['Jobposter_guid'])) {
            echo json_encode(["status" => "error", "message" => "Jobposter_guid is required"]);
            exit;
        }

        $guid = $conn->real_escape_string($_GET['Jobposter_guid']);
        $action = strtolower($data['action'] ?? '');

        if ($action === 'block') {
            $sql = "UPDATE jobposter_crud SET IsActive = 0, Isdeleted = 1 WHERE Jobposter_guid = '$guid'";
        } elseif ($action === 'unblock') {
            $sql = "UPDATE jobposter_crud SET IsActive = 1, Isdeleted = 0 WHERE Jobposter_guid = '$guid'";
        } elseif ($action === 'verify') {
            $sql = "UPDATE jobposter_crud SET isVerified = 1 WHERE Jobposter_guid = '$guid'";
        } elseif ($action === 'unverify') {
            $sql = "UPDATE jobposter_crud SET isVerified = 0 WHERE Jobposter_guid = '$guid'";
        } else {
            echo json_encode([
                "status" => "error",
                "message" => "Invalid action",
                "action_value" => $action,
                "data_received" => $data
            ]);
            exit;
        }

        if ($conn->query($sql)) {
            echo json_encode(["status" => "success", "message" => "Jobposter status updated to $action"]);
        } else {
            echo json_encode(["status" => "error", "message" => $conn->error]);
        }
        break;

    default:
        echo json_encode(["status" => "error", "message" => "Method not supported"]);
        break;
}

$conn->close();
?>
