<?php
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
include "config.php";
function getGuidFromToken()
{
    require_once 'middleware.php';
    if (!function_exists('apache_request_headers')) {
        throw new Exception("Cannot fetch headers: apache_request_headers() not available");
    }
    $headers = apache_request_headers();
    $headers = array_change_key_case($headers, CASE_LOWER);
    $token = $headers['authorization'] ?? '';
    if (str_starts_with($token, 'Bearer ')) {
        $token = substr($token, 7);
    }
    $validation = validateJWTAndGetGuid($token);
    if (!$validation['success']) {
        throw new Exception("JWT validation failed: " . $validation['error']);
    }
    $decodedData = $validation['data'];
    $guid = $decodedData->admin_guid ?? null;
    if (!$guid) {
        throw new Exception("GUID not found in token");
    }
    return $guid;
}
try {
    $user_guid = getGuidFromToken();
    // Read raw input
    $data = json_decode(file_get_contents("php://input"), true);
    $current_password = $data['current_password'] ?? '';
    $new_password = $data['new_password'] ?? '';
    if (empty($current_password) || empty($new_password)) {
        echo json_encode(["success" => false, "message" => "Both current and new password are required"]);
        exit();
    }
    // Fetch current password from DB
    $query = "SELECT password FROM admin_credentials WHERE admin_guid = ? AND isdeleted = 0 LIMIT 1";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $user_guid);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows === 1) {
        $row = $result->fetch_assoc();
        $stored_password = $row['password'];
        // Compare passwords
        if (password_verify($current_password, $stored_password)) {
            // Hash new password
            $new_password_hashed = password_hash($new_password, PASSWORD_DEFAULT);
            // Update password
            $update = "UPDATE admin_credentials SET password = ?, modified_On = NOW() WHERE admin_guid = ?";
            $stmt = $conn->prepare($update);
            $stmt->bind_param("ss", $new_password_hashed, $user_guid);
            if ($stmt->execute()) {
                echo json_encode(["success" => true, "message" => "Password changed successfully"]);
            } else {
                echo json_encode(["success" => false, "message" => "Failed to update password"]);
            }
        } else {
            echo json_encode(["success" => false, "message" => "Current password is incorrect"]);
        }
    } else {
        echo json_encode(["success" => false, "message" => "User not found"]);
    }
} catch (Exception $e) {
    echo json_encode(["success" => false, "message" => $e->getMessage()]);
}
?>