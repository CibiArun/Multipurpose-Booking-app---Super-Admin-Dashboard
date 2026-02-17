<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Allow-Credentials: true");
header("Content-Type: application/json");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(["status" => false, "message" => "Invalid request method. Use GET for dashboard stats."]);
    exit;
}

function getGuidFromToken()
{
    require_once 'middleware.php';
    if (!function_exists('apache_request_headers')) {
        http_response_code(500);
        echo json_encode(["status" => false, "message" => "Server error: Cannot fetch headers"]);
        exit;
    }
    $headers = apache_request_headers();
    $headers = array_change_key_case($headers, CASE_LOWER);
    $token = $headers['authorization'] ?? '';
    
    if (empty($token)) {
        http_response_code(401);
        echo json_encode(["status" => false, "message" => "Authorization token is required"]);
        exit;
    }
    
    if (str_starts_with($token, 'Bearer ')) {
        $token = substr($token, 7);
    }
    
    $validation = validateJWTAndGetGuid($token);
    if (!$validation['success']) {
        http_response_code(401);
        echo json_encode(["status" => false, "message" => "Invalid token: " . $validation['error']]);
        exit;
    }
    
    $decodedData = $validation['data'];
    $guid = $decodedData->admin_guid ?? null;
    if (!$guid) {
        http_response_code(401);
        echo json_encode(["status" => false, "message" => "Admin GUID not found in token"]);
        exit;
    }
    
    return $guid;
}

try {
    $adminGuid = getGuidFromToken();
    
    // Prepare and execute the query
    $stmt = $conn->prepare("SELECT created_On FROM admin_credentials WHERE admin_guid = ? AND isActive = 1 AND isdeleted = 0");
    $stmt->bind_param("s", $adminGuid);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        http_response_code(404);
        echo json_encode(["status" => false, "message" => "Admin not found or inactive"]);
        exit;
    }

    $admin = $result->fetch_assoc();
    $createdOn = new DateTime($admin['created_On']);
    $currentDate = new DateTime();
    $interval = $currentDate->diff($createdOn);
    $yearsActive = $interval->y;


     $userCountQuery = "SELECT COUNT(*) as total_users FROM user_crud WHERE isActive = 1 ";
    $userCountResult = $conn->query($userCountQuery);
    $userCount = $userCountResult->fetch_assoc()['total_users'];
    
    // Get active jobs count (jobs with status 'Accepted')
    $activeJobsQuery = "SELECT COUNT(*) as active_jobs FROM job_booking_history WHERE  isActive = 1 ";
    $activeJobsResult = $conn->query($activeJobsQuery);
    $activeJobsCount = $activeJobsResult->fetch_assoc()['active_jobs'];

    // Prepare the response
    $response = [
        "status" => true,
        "data" => [
            "years_active" => $yearsActive,
            "account_created" => $admin['created_On'],
            "current_date" => $currentDate->format('Y-m-d H:i:s'),
            "total_users" => (int)$userCount,
            "active_jobs" => (int)$activeJobsCount
        ],
        "message" => "Successfully retrieved admin statistics"
    ];

    echo json_encode($response);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["status" => false, "message" => "Server error: " . $e->getMessage()]);
} finally {
    if (isset($stmt)) {
        $stmt->close();
    }
    if (isset($userCountResult)) {
        $userCountResult->free();
    }
    if (isset($activeJobsResult)) {
        $activeJobsResult->free();
    }
    $conn->close();
}
?>