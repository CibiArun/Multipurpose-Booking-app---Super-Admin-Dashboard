<?php
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

require_once 'config.php';
require_once 'vendor/autoload.php';

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$headers = getallheaders();
$authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? '';
if (!$authHeader || !preg_match('/Bearer\s(\S+)/', $authHeader, $matches)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Authorization token missing or invalid']);
    exit;
}

$jwt = $matches[1];
try {
    $decoded = JWT::decode($jwt, new Key($jwt_secret, $jwt_algorithm));
    $adminGuid = $decoded->admin_guid ?? null;

    if (!$adminGuid) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid token: userGuid missing']);
        exit;
    }
} catch (Exception $e) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Token decode failed: ' . $e->getMessage()]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $conn->prepare("SELECT userName, email, phone, profileimg_url, created_On FROM admin_credentials WHERE admin_guid = ? AND isActive = 1 AND isdeleted = 0");
    $stmt->bind_param("s", $adminGuid);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows !== 1) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'User not found']);
    } else {
        $user = $result->fetch_assoc();
        echo json_encode(['success' => true, 'user' => $user]);
    }

    $stmt->close();
    $conn->close();
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {

        $isUpdate = isset($_POST['todo']) && $_POST['todo'] === 'update';
        if (!$isUpdate) {
            throw new Exception("Invalid request");
        }

        $userName = trim($_POST['userName'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');

        if (empty($userName) || empty($email) || empty($phone)) {
            throw new Exception("userName, email, and phone are required");
        }

        $stmt = $conn->prepare("SELECT profileimg_url FROM admin_credentials WHERE admin_guid = ?");
        $stmt->bind_param("s", $adminGuid);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows !== 1) {
            throw new Exception("User not found");
        }

        $currentData = $result->fetch_assoc();
        $currentAvatar = $currentData['profileimg_url'] ?? null;
        $newAvatarPath = $currentAvatar;

        if (!empty($_FILES['avatar']['name'])) {
            $file = $_FILES['avatar'];
            if ($file['error'] !== UPLOAD_ERR_OK) {
                throw new Exception("File upload error: " . $file['error']);
            }

            $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
            $fileType = mime_content_type($file['tmp_name']);
            if (!in_array($fileType, $allowedTypes)) {
                throw new Exception("Only JPG, PNG, and GIF files are allowed");
            }

            // $maxSize = 2 * 1024 * 1024;
            // if ($file['size'] > $maxSize) {
            //     throw new Exception("File size exceeds 2MB limit");
            // }

            $uploadDir = 'uploads/admins/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }

            $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
            $filename = 'admin_' . $adminGuid . '_' . time() . '.' . $extension;
            $targetPath = $uploadDir . $filename;

            if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
                throw new Exception("Failed to upload file");
            }

            $newAvatarPath = $targetPath;
            if ($currentAvatar && $currentAvatar !== $newAvatarPath && file_exists($currentAvatar)) {
                unlink($currentAvatar);
            }
        }

        $stmt = $conn->prepare("UPDATE admin_credentials SET userName = ?, email = ?, phone = ?, profileimg_url = ? WHERE admin_guid = ?");
        $stmt->bind_param("sssss", $userName, $email, $phone, $newAvatarPath, $adminGuid);

        if (!$stmt->execute()) {
            if ($newAvatarPath !== $currentAvatar && $newAvatarPath && file_exists($newAvatarPath)) {
                unlink($newAvatarPath);
            }
            throw new Exception("Update failed: " . $stmt->error);
        }

        echo json_encode([
            'success' => true,
            'message' => 'Profile updated successfully',
            'avatar' => $newAvatarPath
        ]);

    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }

    $conn->close();
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);