<?php
// Handle CORS
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

// Include config file
require_once 'config.php';

// Set content type to JSON
header('Content-Type: application/json');

try {
    $sql = "SELECT jobposter_guid, userName FROM jobposter_crud";
    $result = $conn->query($sql);
    
    if ($result === false) {
        throw new Exception("Error executing query: " . $conn->error);
    }
    
    $data = array();
    
    if ($result->num_rows > 0) {
        // Output data of each row
        while($row = $result->fetch_assoc()) {
            $data[] = array(
                'jobposter_guid' => $row['jobposter_guid'],
                'userName' => $row['userName']
            );
        }
    }
    
    // Close connection
    $conn->close();
    
    // Return JSON response
    echo json_encode(array(
        'success' => true,
        'data' => $data,
        'count' => count($data)
    ));
    
} catch (Exception $e) {
    // Return error response
    echo json_encode(array(
        'success' => false,
        'message' => $e->getMessage()
    ));
}
?>