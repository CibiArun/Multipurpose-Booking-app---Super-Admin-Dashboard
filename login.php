<?php
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

require_once 'config.php';
require_once 'vendor/autoload.php';

use Firebase\JWT\JWT;
use Firebase\JWT\Key;



// CORS preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Allow only POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
    exit;
}

// Read input
$data = json_decode(file_get_contents("php://input"), true);

$identifier = trim($data['identifier'] ?? '');
$password   = trim($data['password'] ?? '');

$errors = [];

// Validate inputs
if (!$identifier) $errors[] = "Email or phone is required";
if (!$password)   $errors[] = "Password is required";

if (!empty($errors)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'errors' => $errors]);
    exit;
}

// Query admin_credentials
$stmt = $conn->prepare("
    SELECT * FROM admin_credentials
    WHERE (email = ? OR phone = ?) AND isActive = 1 AND isDeleted = 0
    LIMIT 1
");
$stmt->bind_param("ss", $identifier, $identifier);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Database error']);
    exit;
}

$result = $stmt->get_result();

if ($result->num_rows !== 1) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Invalid credentials']);
    exit;
}

$admin = $result->fetch_assoc();
$stmt->close();

// Verify password
if (!password_verify($password, $admin['password'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Incorrect password']);
    exit;
}

// Create JWT
$issuedAt = time();
$expire = $issuedAt + $jwt_expiry;

$payload = [
    'iat' => $issuedAt,
    'exp' => $expire,
    'admin_guid' => $admin['admin_guid']
];

try {
    $jwt = JWT::encode($payload, $jwt_secret, $jwt_algorithm);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'JWT generation failed: ' . $e->getMessage()]);
    exit;
}

// Return response
echo json_encode([
    'success' => true,
    'message' => 'Login successful',
    'token' => $jwt,
    'admin' => [
        'admin_guid' => $admin['admin_guid'],
        'userName' => $admin['userName'],
        'email' => $admin['email'],
        'phone' => $admin['phone'],
        'profileimg_url' => $admin['profileimg_url']
    ]
]);

$conn->close();
?>
