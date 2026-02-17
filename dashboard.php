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

try {
    // Function to execute and fetch count from a query
    function getCount($conn, $query) {
        $stmt = $conn->prepare($query);
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return (int)$result[array_key_first($result)];
    }

function getJobCategories($conn) {
        $query = "SELECT dm.domain_name, COUNT(*) as job_count 
                  FROM jobentry j
                  JOIN domain_master dm ON j.domain_id = dm.id
                  WHERE j.isActive = 1 AND j.isDeleted = 0 
                  AND dm.isActive = 1 AND dm.isDeleted = 0
                  ORDER BY job_count DESC
                  LIMIT 5";
        
        $stmt = $conn->prepare($query);
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        
        $categories = [];
        $counts = [];
        
        while ($row = $result->fetch_assoc()) {
            $categories[] = $row['domain_name'];
            $counts[] = (int)$row['job_count'];
        }
        
        $stmt->close();
        return ['categories' => $categories, 'counts' => $counts];
    }

    // Get job categories data
   function getRecentActivities($conn) {
        $query = "SELECT 
                    u.userName as name,
                    jbh.status,
                    jbh.createdOn,
                    CASE 
                        WHEN jbh.status = 'Pending' THEN 'Application submitted'
                        WHEN jbh.status = 'Accepted' THEN 'Project started'
                        WHEN jbh.status = 'Rejected' THEN 'Dispute raised'
                        WHEN jbh.status = 'Closed' THEN 'Payment processed'
                    END as activity_type
                  FROM job_booking_history jbh
                  JOIN user_crud u ON jbh.user_guid = u.user_guid
                  WHERE jbh.isActive = 1 AND jbh.isDeleted = 0
                  ORDER BY jbh.createdOn DESC
                  LIMIT 5";
        
        $stmt = $conn->prepare($query);
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        
        $activities = [];
        
        while ($row = $result->fetch_assoc()) {
            $activities[] = [
                'name' => $row['name'],
                'activity' => $row['activity_type'],
                'time' => timeAgo($row['createdOn'])
            ];
        }
        
        $stmt->close();
        return $activities;
    }

    // Helper function to convert datetime to "X hours ago" format
    function timeAgo($datetime) {
        $time = strtotime($datetime);
        $time = time() - $time;
        
        $units = [
            31536000 => 'year',
            2592000 => 'month',
            604800 => 'week',
            86400 => 'day',
            3600 => 'hour',
            60 => 'minute',
            1 => 'second'
        ];
        
        foreach ($units as $unit => $text) {
            if ($time < $unit) continue;
            $numberOfUnits = floor($time / $unit);
            return $numberOfUnits.' '.$text.(($numberOfUnits>1)?'s':'').' ago';
        }
        
        return 'just now';
    }

    // Function to get monthly user and admin registration data
    function getMonthlyRegistrations($conn) {
        // Get current year
        $currentYear = date('Y');
        
        // Query to get user registrations by month
        $userQuery = "SELECT 
                        MONTH(created_On) as month, 
                        COUNT(*) as count 
                      FROM user_crud 
                      WHERE isActive = 1 AND isDeleted = 0 
                      AND YEAR(created_On) = ?
                      GROUP BY MONTH(created_On)";
        
        // Query to get admin registrations by month
        $adminQuery = "SELECT 
                        MONTH(created_On) as month, 
                        COUNT(*) as count 
                      FROM admin_credentials 
                      WHERE isActive = 1 AND isDeleted = 0 
                      AND YEAR(created_On) = ?
                      GROUP BY MONTH(created_On)";
        
        // Prepare and execute user query
        $userStmt = $conn->prepare($userQuery);
        if (!$userStmt) {
            throw new Exception("Prepare failed for user query: " . $conn->error);
        }
        $userStmt->bind_param("i", $currentYear);
        $userStmt->execute();
        $userResult = $userStmt->get_result();
        
        // Prepare and execute admin query
        $adminStmt = $conn->prepare($adminQuery);
        if (!$adminStmt) {
            throw new Exception("Prepare failed for admin query: " . $conn->error);
        }
        $adminStmt->bind_param("i", $currentYear);
        $adminStmt->execute();
        $adminResult = $adminStmt->get_result();
        
        // Initialize arrays for all months
        $months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        $userCounts = array_fill(0, 12, 0);
        $adminCounts = array_fill(0, 12, 0);
        
        // Process user results
        while ($row = $userResult->fetch_assoc()) {
            $monthIndex = $row['month'] - 1;
            if ($monthIndex >= 0 && $monthIndex < 12) {
                $userCounts[$monthIndex] = (int)$row['count'];
            }
        }
        
        // Process admin results
        while ($row = $adminResult->fetch_assoc()) {
            $monthIndex = $row['month'] - 1;
            if ($monthIndex >= 0 && $monthIndex < 12) {
                $adminCounts[$monthIndex] = (int)$row['count'];
            }
        }
        
        $userStmt->close();
        $adminStmt->close();
        
        // Return only first 6 months (Jan-Jun) as in the example image
        return [
            'months' => array_slice($months, 0, 6),
            'user_counts' => array_slice($userCounts, 0, 6),
            'admin_counts' => array_slice($adminCounts, 0, 6)
        ];
    }

    // Get job categories data
    $jobCategories = getJobCategories($conn);
    
    // Get recent activities
    $recentActivities = getRecentActivities($conn);
    
    // Get monthly registration data
    $monthlyRegistrations = getMonthlyRegistrations($conn);


    
    // Initialize response
   $response = [
    "status" => true,
    "data" => [
        "total_users" => getCount($conn, 
            "SELECT COUNT(*) as user_count FROM user_crud 
            WHERE isActive = 1 AND isDeleted = 0"),

        "total_posters" => getCount($conn, 
            "SELECT COUNT(*) as poster_count FROM jobposter_crud 
            WHERE isActive = 1 AND isDeleted = 0"),


        // New status fields for complete pie chart
        "total_completed" => getCount($conn, 
            "SELECT COUNT(*) as completed_count FROM job_booking_history 
            WHERE isActive = 1 AND isDeleted = 0 AND status = 'Closed'"),

        "total_in_progress" => getCount($conn, 
            "SELECT COUNT(*) as in_progress_count FROM job_booking_history 
            WHERE isActive = 1 AND isDeleted = 0 AND status = 'Accepted'"),

        "total_pending" => getCount($conn, 
            "SELECT COUNT(*) as pending_count FROM job_booking_history 
            WHERE isActive = 1 AND isDeleted = 0 AND status = 'Pending'"),

        "total_cancelled" => getCount($conn, 
            "SELECT COUNT(*) as cancelled_count FROM job_booking_history 
            WHERE isActive = 1 AND isDeleted = 0 AND status = 'Rejected'"),

        "total_active_projects" => getCount($conn, 
            "SELECT COUNT(*) as active_count FROM job_booking_history 
            WHERE isActive = 1 AND isDeleted = 0 AND status != 'Closed'"),


             "job_categories" => $jobCategories['categories'],
            "job_counts" => $jobCategories['counts'],
            "recent_activities" => $recentActivities,
             "user_growth" => [
                "months" => $monthlyRegistrations['months'],
                "user_counts" => $monthlyRegistrations['user_counts'],
                "admin_counts" => $monthlyRegistrations['admin_counts']
            ]
    ]
];

    // Close DB connection
    $conn->close();

    http_response_code(200);
    echo json_encode($response);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "status" => false,
        "message" => "Error retrieving dashboard statistics",
        "error" => $e->getMessage()
    ]);
}
?>