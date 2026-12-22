<?php
session_start();

use App\Helpers\UserHelper;

require_once __DIR__ . '/../../app/Helpers/UserHelper.php';

// DB table to use
$table = 'departments';

// Table's primary key
$primaryKey = 'id';

$columns = array(
    array('db' => '`u`.`id`', 'dt' => 'id', 'field' => 'id'),
    array('db' => '`u`.`company_name`', 'dt' => 'company_name', 'field' => 'company_name'),
    array('db' => '`u`.`department_name`', 'dt' => 'department_name', 'field' => 'department_name'),
    array('db' => '`u`.`max_employees`', 'dt' => 'max_employees', 'field' => 'max_employees'),
    array('db' => '`u`.`current_employees`', 'dt' => 'current_employees', 'field' => 'current_employees'),
    array('db' => '`u`.`available_employees`', 'dt' => 'available_employees', 'field' => 'available_employees')
);

// SQL server connection information
require('config.php');
$sql_details = array(
    'user' => $db_username,
    'pass' => $db_password,
    'db'   => $db_name,
    'host' => $db_host
);

require('ssp.customized.class.php');

$empJoinCondition = "`e`.`emp_department` = `d`.`id` AND `e`.`deleted` = 0 AND `e`.`is_resigned` = 0";
$whereConditions = "WHERE 1 = 1";

// Add company filter
if (!empty($_REQUEST['company']) && $_REQUEST['company'] != 'All') {
    $company = intval($_REQUEST['company']);
    $whereConditions .= " AND `d`.`company_id` = $company";
}

// Add department filter
if (!empty($_REQUEST['department']) && $_REQUEST['department'] != 'All') {
    $department = intval($_REQUEST['department']);
    $whereConditions .= " AND `d`.`id` = $department";
}

// Add user access rights filter
$userId = UserHelper::getLoggedInUserId();

if ($userId) {
    $mysqli = new mysqli($db_host, $db_username, $db_password, $db_name);

    if ($mysqli->connect_error) {
        echo json_encode(['error' => 'Database connection failed']);
        exit;
    }

    // Get company IDs and branch IDs from user_has_companies
    $companyIds = [];
    $branchIds = [];
    $companyQuery = "SELECT company_id, branch_id FROM user_has_companies WHERE user_id = ?";
    $stmt = $mysqli->prepare($companyQuery);

    if ($stmt) {
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            if (!empty($row['company_id'])) {
                $companyIds[] = $row['company_id'];
            }
            if (!empty($row['branch_id'])) {
                $branchIds[] = $row['branch_id'];
            }
        }
        $stmt->close();
    }

    // Apply company filter
    if (!empty($companyIds)) {
        $escapedCompanyIds = array_map(function($id) use ($mysqli) {
            return "'" . $mysqli->real_escape_string($id) . "'";
        }, $companyIds);

        $companyIdsList = implode(',', $escapedCompanyIds);
        $whereConditions .= " AND `d`.`company_id` IN ($companyIdsList)";
    }

    // Apply branch filter to employee join so departments with 0 matching employees still appear
    if (!empty($branchIds)) {
        $branchIdsList = implode(',', array_map('intval', $branchIds));
        $empJoinCondition .= " AND `e`.`emp_location` IN ($branchIdsList)";
    }

    $accessibleEmployeeIds = UserHelper::getAccessibleEmployeeIds($userId, $mysqli);

    if (!empty($accessibleEmployeeIds)) {
        $empIds = implode(',', array_map('intval', $accessibleEmployeeIds));
        $empJoinCondition .= " AND `e`.`emp_id` IN ($empIds)";
    } else {
        $empJoinCondition .= " AND 1 = 0";
    }

    $mysqli->close();
}

$sql = "SELECT 
    `d`.`id`,
    `c`.`name` AS `company_name`,
    `d`.`name` AS `department_name`,
    COALESCE(`d`.`max_employees`, 0) AS `max_employees`,
    COUNT(`e`.`id`) AS `current_employees`,
    CASE 
        WHEN COALESCE(`d`.`max_employees`, 0) = 0 THEN '-'
        ELSE CAST((COALESCE(`d`.`max_employees`, 0) - COUNT(`e`.`id`)) AS CHAR)
    END AS `available_employees`
FROM `departments` AS `d`
INNER JOIN `companies` AS `c` ON `d`.`company_id` = `c`.`id`
LEFT JOIN `employees` AS `e` ON $empJoinCondition
$whereConditions
GROUP BY `d`.`id`, `c`.`name`, `d`.`name`, `d`.`max_employees`";

$joinQuery = "FROM (" . $sql . ") as `u`";
$extraWhere = "";

echo json_encode(SSP::simple($_REQUEST, $sql_details, $table, $primaryKey, $columns, $joinQuery, $extraWhere));
?>
