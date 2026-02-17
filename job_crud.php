<?php
// Handle CORS
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

require_once 'config.php';

// Simple request handling
$requestMethod = $_SERVER['REQUEST_METHOD'];
$job_guid = $_GET['job_guid'] ?? null;

switch ($requestMethod) {
    case 'GET':
        if ($job_guid) {
            getJob($job_guid);
        } else {
            getJobs();
        }
        break;
    case 'POST':
        createJob();
        break;
    case 'PUT':
        if ($job_guid) {
            updateJob($job_guid);
        } else {
            http_response_code(400);
            echo json_encode(['error' => 'Job ID required']);
        }
        break;
    case 'DELETE':
        if ($job_guid) {
            deleteJob($job_guid);
        } else {
            http_response_code(400);
            echo json_encode(['error' => 'Job ID required']);
        }
        break;
    default:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        break;
}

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
    $guid = $decodedData->userGuid ?? null;
    if (!$guid) {
        throw new Exception("GUID not found in token");
    }
    return $guid;
}

function getJobs() {
    global $conn;

    $sql = "SELECT 
    je.*,
    jc.userName AS jobposter_name,
    dm.domain_name AS domain_name,
    em.experiance_name AS experience_name
            FROM jobentry je
            JOIN jobposter_crud jc ON jc.jobposter_guid = je.jobposter_guid
            join domain_master dm ON dm.id = je.domain_id
            join experience_master em ON em.id = je.experience_id
            WHERE je.isDeleted = 0";
    $result = $conn->query($sql);

    $jobs = [];
    if ($result->num_rows > 0) {
        while($row = $result->fetch_assoc()) {
            if ($row['skill_id'] !== null) {
                $row['skill_id'] = json_decode($row['skill_id'], true);
            }
            $jobs[] = $row;
        }
    }

    echo json_encode(['success' => true , 'data' => $jobs]);
}

function getJob($id) {
    global $conn;

    $stmt = $conn->prepare("SELECT *, 
            CASE 
                WHEN skill_id IS NOT NULL THEN JSON_UNQUOTE(skill_id)
                ELSE NULL
            END AS skill_id
            FROM jobentry WHERE job_guid = ? AND isDeleted = 0");
    $stmt->bind_param("s", $id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $job = $result->fetch_assoc();
        // Decode the skill_id if it exists
        if ($job['skill_id'] !== null) {
            $job['skill_id'] = json_decode($job['skill_id'], true);
        }
        echo json_encode($job);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Job not found']);
    }
}

function createJob() {
    global $conn;

    $data = json_decode(file_get_contents('php://input'), true);

        $job_guid = generateUUID();

    if (!isset($job_guid) || !isset($data['jobTitle']) || !isset($data['jobDescription'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing required fields']);
        return;
    }

$skill_id = null;
if (isset($data['skill_id'])) {
    $raw_skill_id = $data['skill_id'];
    if (is_string($raw_skill_id)) {
        $decoded = json_decode($raw_skill_id, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $skill_id = json_encode(array_map('intval', $decoded));
        }
    } else if (is_array($raw_skill_id)) {
        $skill_id = json_encode(array_map('intval', $raw_skill_id));
    }
}
    $jobposter_guid = $data['jobposter_guid'];
    $domain_id = $data['domain_id'] ?? null;
    $experience_id = $data['experience_id'] ?? null;
    $projectType = $data['projectType'] ?? null;
    $budget = $data['budget'] ?? null;
    $projectDuration = $data['projectDuration'] ?? null;
    $additionalInformations = $data['additionalInformations'] ?? null;
    $isPublished = $data['isPublished'] ?? 0;
    $isActive = $data['isActive'] ?? 1;
    $isDeleted = $data['isDeleted'] ?? 0;

    // Generate UUID if not provided
    if (!$job_guid) {
        $uuidResult = $conn->query("SELECT UUID() as uuid");
        $uuidRow = $uuidResult->fetch_assoc();
        $job_guid = $uuidRow['uuid'];
    }

    $stmt = $conn->prepare("INSERT INTO jobentry (
        jobposter_guid, job_guid, jobTitle, jobDescription, domain_id, experience_id,
        projectType, budget, projectDuration, skill_id, additionalInformations,
        isPublished, isActive, isDeleted, createdOn, modifiedOn
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");

    $stmt->bind_param(
        "ssssiisdsssiii",
        $jobposter_guid,
        $job_guid,
        $data['jobTitle'],
        $data['jobDescription'],
        $domain_id,
        $experience_id,
        $projectType,
        $budget,
        $projectDuration,
        $skill_id,
        $additionalInformations,
        $isPublished,
        $isActive,
        $isDeleted
    );

    if ($stmt->execute()) {
        $newId = $conn->insert_id;
        http_response_code(201);
        echo json_encode([
            "success" => true,
            'message' => 'Job created successfully',
            'id' => $newId
        ]);
    } else {
        http_response_code(500);
        echo json_encode(['error' => $conn->error]);
    }
}

function updateJob($id) {
    global $conn;

    $data = json_decode(file_get_contents('php://input'), true);

    // Handle skill_id conversion
    if (isset($data['skill_id'])) {
        if (is_string($data['skill_id'])) {
            $decoded = json_decode($data['skill_id'], true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $data['skill_id'] = array_map('intval', $decoded);
            }
        } else if (is_array($data['skill_id'])) {
            $data['skill_id'] = array_map('intval', $data['skill_id']);
        }
        $data['skill_id'] = json_encode($data['skill_id']);
    }

    // Rest of the function remains the same...
    // Check if job exists
    $checkStmt = $conn->prepare("SELECT job_guid FROM jobentry WHERE job_guid = ? AND isDeleted = 0");
    $checkStmt->bind_param("s", $id);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();

    if ($checkResult->num_rows === 0) {
        http_response_code(404);
        echo json_encode(['error' => 'Job not found']);
        return;
    }

    // Build dynamic update query
    $updates = [];
    $params = [];
    $types = '';

    $fields = [
        'jobTitle' => 's',
        'jobDescription' => 's',
        'domain_id' => 'i',
        'experience_id' => 'i',
        'projectType' => 's',
        'budget' => 'd',
        'projectDuration' => 's',
        'skill_id' => 's',
        'additionalInformations' => 's',
        'isPublished' => 'i',
        'isActive' => 'i'
    ];

    foreach ($fields as $field => $type) {
        if (isset($data[$field])) {
            $updates[] = "$field = ?";
            $params[] = $data[$field];
            $types .= $type;
        }
    }

    if (empty($updates)) {
        http_response_code(400);
        echo json_encode(['error' => 'No fields to update']);
        return;
    }

    $updates[] = "modifiedOn = NOW()";
    $query = "UPDATE jobentry SET " . implode(', ', $updates) . " WHERE job_guid = ?";
    $types .= 's';
    $params[] = $id;

    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);

    if ($stmt->execute()) {
        echo json_encode(['success' => true ,  'message' => 'Job updated successfully']);
    } else {
        http_response_code(500);
        echo json_encode(['error' => $conn->error]);
    }
}

function deleteJob($id) {
    global $conn;

    $stmt = $conn->prepare("DELETE FROM jobentry WHERE job_guid = ?");
    $stmt->bind_param("s", $id);

    if ($stmt->execute()) {
        echo json_encode(['success' => true , 'message' => 'Job deleted successfully']);
    } else {
        http_response_code(500);
        echo json_encode(['error' => $conn->error]);
    }
}

$conn->close();
?>