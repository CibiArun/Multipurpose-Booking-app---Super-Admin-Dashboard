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
        if (isset($_GET['user_guid'])) {
            $userGuid = $conn->real_escape_string($_GET['user_guid']);
            $sql = "SELECT * FROM user_crud WHERE user_guid = '$userGuid' AND isDeleted = 0";
        } else {
            $sql = "
            SELECT 
            id,
            user_guid,
            userName,
            email,
            phone,
            profession,
            skillset,
            domain,
            profileimg_url,
            created_On,
            isActive,
            isDeleted 
            FROM user_crud ORDER BY id DESC";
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

            $userGuid = $_POST['user_guid'] ?? null;
            $name = trim($_POST['name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $password = trim($_POST['password'] ?? '');

            $profession = trim($_POST['profession'] ?? '');
            $domain = trim($_POST['domain'] ?? '');
            $skillsRaw = $_POST['skills'] ?? '[]';

            if (empty($name) || empty($email) || empty($phone)) {
                throw new Exception("Name, email, and phone are required");
            }

            $skillsArray = is_array($skillsRaw) ? $skillsRaw : json_decode($skillsRaw, true);
            if (!is_array($skillsArray)) {
                throw new Exception("Invalid skills format");
            }
            $skillsJson = json_encode($skillsArray);

             if (!empty($password)) {
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        } else {
            if ($isUpdate) {
                // For updates where password isn't changed, keep existing hash
                $stmt = $conn->prepare("SELECT password FROM user_crud WHERE user_guid = ?");
                $stmt->bind_param("s", $userGuid);
                $stmt->execute();
                $result = $stmt->get_result();
                $row = $result->fetch_assoc();
                $hashedPassword = $row['password'];
            } else {
                throw new Exception("Password is required for new users");
            }
        }

            $imagePath = null;
            if (!empty($_FILES['avatar']['name'])) {
                $file = $_FILES['avatar'];

                if ($file['error'] !== UPLOAD_ERR_OK) {
                    throw new Exception("Image upload error: " . $file['error']);
                }

                $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
                $fileType = mime_content_type($file['tmp_name']);
                if (!in_array($fileType, $allowedTypes)) {
                    throw new Exception("Only JPG, PNG, and GIF images are allowed");
                }

              

                $uploadDir = 'uploads/users/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }

                $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
                $fileName = 'user_' . uniqid() . '.' . $ext;
                $targetPath = $uploadDir . $fileName;

                if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
                    throw new Exception("Failed to save uploaded image");
                }

                $imagePath = $targetPath;
            }

            $isActive = 1;
            $isDeleted = 0;

            if ($isUpdate && $userGuid) {
                $query = "UPDATE user_crud SET userName=?, email=?, phone=?, password=?, profession=?, skillset=?, domain=?, profileimg_url=?, modified_On=NOW() WHERE user_guid=?";
                $stmt = $conn->prepare($query);
                $stmt->bind_param("sssssssss", $name, $email, $phone, $password, $profession, $skillsJson, $domain, $imagePath, $userGuid);
            } else {
                $userGuid = generateUUID();
                $query = "INSERT INTO user_crud (user_guid, userName, email, phone, password, profession, skillset, domain, profileimg_url, created_On, isActive, isdeleted) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?)";
                $stmt = $conn->prepare($query);
                $stmt->bind_param("sssssssssss", $userGuid, $name, $email, $phone, $password, $profession, $skillsJson, $domain, $imagePath, $isActive, $isDeleted);
            }

            if (!$stmt->execute()) {
                throw new Exception("Database error: " . $stmt->error);
            }

            echo json_encode([
                'success' => true,
                'message' => $isUpdate ? 'User updated successfully' : 'User created successfully',
                'user_guid' => $userGuid,
                'profileimg_url' => $imagePath
            ]);

        } catch (Exception $e) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }

        break;

    case 'DELETE':
        if (!isset($_GET['user_guid'])) {
            echo json_encode(["status" => "error", "message" => "user_guid is required"]);
            exit;
        }
        $userGuid = $conn->real_escape_string($_GET['user_guid']);
        $sql = "DELETE FROM user_crud WHERE user_guid = '$userGuid'";
        if ($conn->query($sql)) {
            echo json_encode(["status" => "success", "message" => "User deleted"]);
        } else {
            echo json_encode(["status" => "error", "message" => $conn->error]);
        }
        break;

    case 'PATCH':
        if (!isset($_GET['user_guid'])) {
            echo json_encode(["status" => "error", "message" => "user_guid is required in URL"]);
            exit;
        }
        $input = file_get_contents("php://input");
        $data = json_decode($input, true);

        $userGuid = $conn->real_escape_string($_GET['user_guid']);
        $action = strtolower($conn->real_escape_string($data['action'] ?? ''));

        if ($action === 'block') {
            $sql = "UPDATE user_crud SET isActive = 0, isDeleted = 1 WHERE user_guid = '$userGuid'";
        } elseif ($action === 'unblock') {
            $sql = "UPDATE user_crud SET isActive = 1, isDeleted = 0 WHERE user_guid = '$userGuid'";
        } else {
            echo json_encode(["status" => "error", "message" => "Invalid action"]);
            exit;
        }

        if ($conn->query($sql)) {
            echo json_encode(["status" => "success", "message" => "User status updated to $action"]);
        } else {
            echo json_encode(["status" => "error", "message" => $conn->error]);
        }
        break;

    default:
        echo json_encode(["status" => "error", "message" => "Method not supported"]);
        break;
}

$conn->close();