<?php
header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET");

include "config.php";

// Get filters
$timeRange = isset($_GET['timeRange']) ? $_GET['timeRange'] : '';
$jobposterGuid = isset($_GET['jobposter_guid']) ? trim($_GET['jobposter_guid']) : '';

// Define dynamic date filters
$jbDateCondition = $jeDateCondition = $uDateCondition = $jpDateCondition = '';

if ($timeRange === '7days') {
    $jbDateCondition = " AND jb.createdOn >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
    $jeDateCondition = " AND je.createdOn >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
    $uDateCondition  = " AND u.created_On >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
    $jpDateCondition = " AND jp.created_On >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
} elseif ($timeRange === '30days') {
    $jbDateCondition = " AND jb.createdOn >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
    $jeDateCondition = " AND je.createdOn >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
    $uDateCondition  = " AND u.created_On >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
    $jpDateCondition = " AND jp.created_On >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
} elseif ($timeRange === '90days') {
    $jbDateCondition = " AND jb.createdOn >= DATE_SUB(NOW(), INTERVAL 90 DAY)";
    $jeDateCondition = " AND je.createdOn >= DATE_SUB(NOW(), INTERVAL 90 DAY)";
    $uDateCondition  = " AND u.created_On >= DATE_SUB(NOW(), INTERVAL 90 DAY)";
    $jpDateCondition = " AND jp.created_On >= DATE_SUB(NOW(), INTERVAL 90 DAY)";
} elseif ($timeRange === '1year') {
    $jbDateCondition = " AND jb.createdOn >= DATE_SUB(NOW(), INTERVAL 1 YEAR)";
    $jeDateCondition = " AND je.createdOn >= DATE_SUB(NOW(), INTERVAL 1 YEAR)";
    $uDateCondition  = " AND u.created_On >= DATE_SUB(NOW(), INTERVAL 1 YEAR)";
    $jpDateCondition = " AND jp.created_On >= DATE_SUB(NOW(), INTERVAL 1 YEAR)";
}

try {
    // TOTAL USERS
    $userQuery = "
       SELECT COUNT(DISTINCT u.user_guid) as total_users
        FROM user_crud u
        LEFT outer JOIN job_booking_history jb ON jb.user_guid = u.user_guid
        WHERE u.isActive = 1 AND u.isdeleted = 0   $jbDateCondition";
    if (!empty($jobposterGuid)) {
        $userQuery .= " AND jb.Jobposter_guid = '" . $conn->real_escape_string($jobposterGuid) . "'";
    }
    $userData = $conn->query($userQuery)->fetch_assoc();

    // TOTAL JOBPOSTERS
    $posterQuery = "
        SELECT COUNT(DISTINCT jp.Jobposter_guid) AS total_jobposters
        FROM jobposter_crud jp
        LEFT JOIN jobentry je ON jp.Jobposter_guid = je.Jobposter_guid
        WHERE jp.IsActive = 1 AND jp.IsDeleted = 0 $jeDateCondition";
    if (!empty($jobposterGuid)) {
        $posterQuery .= " AND jp.Jobposter_guid = '" . $conn->real_escape_string($jobposterGuid) . "'";
    }
    $posterData = $conn->query($posterQuery)->fetch_assoc();

    // TOTAL REVENUE
    $revenueQuery = "
        SELECT SUM(jb.bidprice) as total_revenue
        FROM job_booking_history jb
        WHERE jb.status = 'Closed' AND jb.isActive = 1 AND jb.isDeleted = 0 $jbDateCondition";
    if (!empty($jobposterGuid)) {
        $revenueQuery .= " AND jb.Jobposter_guid = '" . $conn->real_escape_string($jobposterGuid) . "'";
    }
    $revenueData = $conn->query($revenueQuery)->fetch_assoc();

    // COMPLETION RATE
    $completionQuery = "
        SELECT
            SUM(CASE WHEN jb.status = 'Closed' THEN 1 ELSE 0 END) as closed_count,
            SUM(CASE WHEN jb.status IN ('Accepted','Closed') THEN 1 ELSE 0 END) as total_completed
        FROM job_booking_history jb
        WHERE jb.isActive = 1 AND jb.isDeleted = 0 $jbDateCondition";
    if (!empty($jobposterGuid)) {
        $completionQuery .= " AND jb.Jobposter_guid = '" . $conn->real_escape_string($jobposterGuid) . "'";
    }
    $completionData = $conn->query($completionQuery)->fetch_assoc();
    $completionRate = ($completionData['total_completed'] > 0)
        ? round(($completionData['closed_count'] / $completionData['total_completed']) * 100, 2)
        : 0;

    // DOMAIN-WISE JOBPOSTERS
    $domainWisePosters = [];
    $domainQuery = "
        SELECT d.id AS domain_id, d.domain_name, COUNT(DISTINCT jp.Jobposter_guid) AS total_jobposters
        FROM domain_master d
        LEFT JOIN jobposter_crud jp ON jp.domain = d.id AND jp.IsActive = 1 AND jp.IsDeleted = 0
        LEFT JOIN job_booking_history jb ON jb.Jobposter_guid = jp.Jobposter_guid AND jb.isActive = 1 AND jb.isDeleted = 0 $jbDateCondition
        WHERE d.isActive = 1 AND d.isDeleted = 0";
    if (!empty($jobposterGuid)) {
        $domainQuery .= " AND jp.Jobposter_guid = '" . $conn->real_escape_string($jobposterGuid) . "'";
    }
    $domainQuery .= " GROUP BY d.id, d.domain_name ORDER BY d.domain_name ASC";
    $result = $conn->query($domainQuery);
    while ($row = $result->fetch_assoc()) {
        $domainWisePosters[] = [
            "domain_id" => $row['domain_id'],
            "domain_name" => $row['domain_name'],
            "total_jobposters" => (int)$row['total_jobposters']
        ];
    }

    // FREELANCER GROWTH
    $freelancerGrowth = [];
    $freelancerQuery = "
        SELECT DATE_FORMAT(u.created_On, '%Y-%m') AS month, COUNT(DISTINCT u.user_guid) AS count
        FROM user_crud u
        LEFT JOIN job_booking_history jb ON jb.user_guid = u.user_guid
        WHERE u.isActive = 1 AND u.isDeleted = 0 $jbDateCondition";
    if (!empty($jobposterGuid)) {
        $freelancerQuery .= " AND jb.Jobposter_guid = '" . $conn->real_escape_string($jobposterGuid) . "'";
    }
    $freelancerQuery .= " GROUP BY month ORDER BY month";
    $result = $conn->query($freelancerQuery);
    while ($row = $result->fetch_assoc()) {
        $freelancerGrowth[] = $row;
    }

    // CLIENT GROWTH
    $clientGrowth = [];
    $clientQuery = "
        SELECT DATE_FORMAT(je.createdOn, '%Y-%m') AS month, COUNT(*) AS count
        FROM jobentry je
        LEFT JOIN jobposter_crud jp ON jp.Jobposter_guid = je.Jobposter_guid
        WHERE je.IsActive = 1 AND je.IsDeleted = 0 $jeDateCondition";
    if (!empty($jobposterGuid)) {
        $clientQuery .= " AND jp.Jobposter_guid = '" . $conn->real_escape_string($jobposterGuid) . "'";
    }
    $clientQuery .= " GROUP BY month ORDER BY month";
    $result = $conn->query($clientQuery);
    while ($row = $result->fetch_assoc()) {
        $clientGrowth[] = $row;
    }

    // MONTHLY REVENUE
    $monthlyRevenue = [];
    $monthlyRevenueQuery = "
        SELECT DATE_FORMAT(jb.createdOn, '%Y-%m') AS month, SUM(jb.bidprice) AS total_revenue
        FROM job_booking_history jb
        WHERE jb.status = 'Closed' AND jb.isActive = 1 AND jb.isDeleted = 0 $jbDateCondition";
    if (!empty($jobposterGuid)) {
        $monthlyRevenueQuery .= " AND jb.Jobposter_guid = '" . $conn->real_escape_string($jobposterGuid) . "'";
    }
    $monthlyRevenueQuery .= " GROUP BY month ORDER BY month";
    $result = $conn->query($monthlyRevenueQuery);
    while ($row = $result->fetch_assoc()) {
        $monthlyRevenue[] = $row;
    }

    // PROJECT STATUS DISTRIBUTION
    $statusData = [];
    $statusQuery = "
        SELECT jb.status, COUNT(*) AS count
        FROM job_booking_history jb
        WHERE jb.isActive = 1 AND jb.isDeleted = 0 $jbDateCondition";
    if (!empty($jobposterGuid)) {
        $statusQuery .= " AND jb.Jobposter_guid = '" . $conn->real_escape_string($jobposterGuid) . "'";
    }
    $statusQuery .= " GROUP BY jb.status";
    $result = $conn->query($statusQuery);
    while ($row = $result->fetch_assoc()) {
        $statusData[] = $row;
    }

    // TOP FREELANCERS
    $topFreelancers = [];
    $topFreelancersQuery = "
        SELECT u.userName AS name,
               d.domain_name AS category,
               COUNT(jb.id) AS jobs,
               ROUND(AVG(r.rating), 1) AS rating,
               SUM(jb.bidprice) AS earnings
        FROM user_crud u
        LEFT JOIN domain_master d ON u.domain = d.id
        LEFT JOIN job_booking_history jb ON jb.user_guid = u.user_guid AND jb.status = 'Closed' AND jb.isActive = 1 AND jb.isDeleted = 0 $jbDateCondition
        LEFT JOIN reviews r ON r.reviewer_guid = u.user_guid
        WHERE u.isActive = 1 AND u.isDeleted = 0";
    if (!empty($jobposterGuid)) {
        $topFreelancersQuery .= " AND jb.Jobposter_guid = '" . $conn->real_escape_string($jobposterGuid) . "'";
    }
    $topFreelancersQuery .= " GROUP BY u.id ORDER BY rating DESC, earnings DESC LIMIT 5";
    $result = $conn->query($topFreelancersQuery);
    while ($row = $result->fetch_assoc()) {
        $topFreelancers[] = $row;
    }

    // WEEKLY ACTIVITY
    $weeklyActivity = [];
    $weeklyQuery = "
        SELECT DAYNAME(u.created_On) AS day, COUNT(DISTINCT u.user_guid) AS active_users
        FROM user_crud u
        LEFT JOIN job_booking_history jb ON jb.user_guid = u.user_guid
        WHERE u.isActive = 1 AND u.isDeleted = 0  $uDateCondition";
    if (!empty($jobposterGuid)) {
        $weeklyQuery .= " AND jb.Jobposter_guid = '" . $conn->real_escape_string($jobposterGuid) . "'";
    }
    $weeklyQuery .= " GROUP BY day ORDER BY FIELD(day, 'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday')";
    $result = $conn->query($weeklyQuery);
    while ($row = $result->fetch_assoc()) {
        $weeklyActivity[] = $row;
    }

    // ✅ FINAL OUTPUT
    echo json_encode([
        "success" => true,
        "filters" => [
            "timeRange" => $timeRange,
            "jobposterGuid" => $jobposterGuid
        ],
        "data" => [
            "total_users" => (int)$userData['total_users'],
            "total_jobposters" => (int)$posterData['total_jobposters'],
            "total_revenue" => (float)$revenueData['total_revenue'],
            "completion_rate_percent" => $completionRate,
            "domainwise_jobposters" => $domainWisePosters,
            "user_growth" => [
                "freelancers" => $freelancerGrowth,
                "clients" => $clientGrowth
            ],
            "monthly_revenue" => $monthlyRevenue,
            "project_status_distribution" => $statusData,
            "top_freelancers" => $topFreelancers,
            "weekly_user_activity" => $weeklyActivity
        ]
    ]);
} catch (Exception $e) {
    echo json_encode([
        "success" => false,
        "message" => "Error: " . $e->getMessage()
    ]);
}
?>


