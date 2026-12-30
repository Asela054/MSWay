<?php
session_start();

use App\Helpers\EmployeeHelper;
use App\Helpers\UserHelper;

require_once __DIR__ . '/../../app/Helpers/EmployeeHelper.php';
require_once __DIR__ . '/../../app/Helpers/UserHelper.php';

$table = 'employee_work_rates';
$primaryKey = 'id';

// employee_work_rates table eke ma thiyena columns
$rateColumns = array(
    'work_year', 'work_month', 'work_days', 'working_week_days', 'work_hours',
    'leave_days', 'nopay_days', 'emp_late_hours',
    'normal_rate_otwork_hrs', 'double_rate_otwork_hrs', 'triple_rate_otwork_hrs',
    'holiday_nopay_days', 'holiday_normal_ot_hrs', 'holiday_double_ot_hrs',
);

$columns = array(
    array('db' => '`wr`.`id`', 'dt' => 'id', 'field' => 'id'),
    array('db' => '`employees`.`emp_id`', 'dt' => 'emp_id', 'field' => 'emp_id'),
    array('db' => '`wr`.`emp_etfno`', 'dt' => 'emp_etfno', 'field' => 'emp_etfno'),
    array('db' => '`employees`.`calling_name`', 'dt' => 'calling_name', 'field' => 'calling_name'),
    array('db' => '`employees`.`emp_name_with_initial`', 'dt' => 'emp_name_with_initial', 'field' => 'emp_name_with_initial'),
    array('db' => '`employees`.`emp_name_with_initial`', 'dt' => 'employee_display', 'field' => 'emp_name_with_initial',
        'formatter' => function ($d, $row) {
            $employee = (object)[
                'emp_name_with_initial' => $row['emp_name_with_initial'],
                'calling_name' => $row['calling_name'],
                'emp_id' => $row['emp_id'],
            ];
            return EmployeeHelper::getDisplayName($employee);
        }
    ),
    array('db' => '`departments`.`name`', 'dt' => 'dep_name', 'field' => 'dep_name', 'as' => 'dep_name'),
    array('db' => '`branches`.`location`', 'dt' => 'location', 'field' => 'location'),
);

foreach ($rateColumns as $col) {
    $columns[] = array('db' => "`wr`.`$col`", 'dt' => $col, 'field' => $col);
}

require('config.php');

$sql_details = array(
    'user' => $db_username,
    'pass' => $db_password,
    'db'   => $db_name,
    'host' => $db_host
);

require('ssp.customized.class.php');

$joinQuery = "FROM `employee_work_rates` AS `wr`
    LEFT JOIN `employees` ON `wr`.`emp_id` = `employees`.`id`
    LEFT JOIN `departments` ON `employees`.`emp_department` = `departments`.`id`
    LEFT JOIN `branches` ON `employees`.`emp_location` = `branches`.`id`";

// ---------- Filters (int cast kara ati nisa SQL injection wenne na) ----------
$extraWhere = "1 = 1";

if (!empty($_POST['company'])) {
    $extraWhere .= " AND `employees`.`emp_company` = " . (int)$_POST['company'];
}
if (!empty($_POST['department'])) {
    $extraWhere .= " AND `employees`.`emp_department` = " . (int)$_POST['department'];
}
if (!empty($_POST['location'])) {
    $extraWhere .= " AND `employees`.`emp_location` = " . (int)$_POST['location'];
}
if (!empty($_POST['employee'])) {
    $extraWhere .= " AND `employees`.`emp_id` = " . (int)$_POST['employee'];
}
// month input eken enne "YYYY-MM"
if (!empty($_POST['month']) && preg_match('/^(\d{4})-(\d{2})$/', $_POST['month'], $m)) {
    $extraWhere .= " AND `wr`.`work_year` = " . (int)$m[1];
    $extraWhere .= " AND CAST(`wr`.`work_month` AS UNSIGNED) = " . (int)$m[2];
}

// ---------- User access rights ----------
$userId = UserHelper::getLoggedInUserId();

if (!$userId) {
    echo json_encode(['error' => 'Unauthorized. Please log in again.']);
    exit;
}

$mysqli = new mysqli($db_host, $db_username, $db_password, $db_name);

if ($mysqli->connect_error) {
    echo json_encode(['error' => 'Database connection failed']);
    exit;
}

$companyIds = [];
$branchIds = [];
$stmt = $mysqli->prepare("SELECT company_id, branch_id FROM user_has_companies WHERE user_id = ?");

if ($stmt) {
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        $companyIds[] = $row['company_id'];
        $branchIds[] = $row['branch_id'];
    }
    $stmt->close();
}

if (!empty($companyIds)) {
    $companyIdsList = implode(',', array_map(function ($id) use ($mysqli) {
        return "'" . $mysqli->real_escape_string($id) . "'";
    }, $companyIds));
    $extraWhere .= " AND `employees`.`emp_company` IN ($companyIdsList)";
}

if (!empty($branchIds)) {
    $branchIdsList = implode(',', array_map('intval', $branchIds));
    $extraWhere .= " AND `employees`.`emp_location` IN ($branchIdsList)";
}

$accessibleEmployeeIds = UserHelper::getAccessibleEmployeeIds($userId, $mysqli);

if (!empty($accessibleEmployeeIds)) {
    $empIds = implode(',', array_map('intval', $accessibleEmployeeIds));
    $extraWhere .= " AND `employees`.`emp_id` IN ($empIds)";
} else {
    $extraWhere .= " AND 1 = 0";
}

$mysqli->close();

try {
    echo json_encode(
        SSP::simple($_POST, $sql_details, $table, $primaryKey, $columns, $joinQuery, $extraWhere)
    );
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}