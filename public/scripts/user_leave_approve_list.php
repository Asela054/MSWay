<?php
session_start();
// Include the EmployeeHelper class
use App\Helpers\EmployeeHelper;
use App\Helpers\UserHelper;

// Correct path resolution for Laravel - use base path or proper autoloading
require_once __DIR__ . '/../../app/Helpers/EmployeeHelper.php';
require_once __DIR__ . '/../../app/Helpers/UserHelper.php';

$table = 'leaves';
$primaryKey = 'id';

$columns = array(
    array('db' => '`sub`.`id`', 'dt' => 'id', 'field' => 'id'),
    array('db' => '`sub`.`emp_id`', 'dt' => 'emp_id', 'field' => 'emp_id', 'visible' => false),
    array('db' => '`sub`.`emp_name_with_initial`', 'dt' => 'emp_name_with_initial', 'field' => 'emp_name_with_initial', 'visible' => false),
    array('db' => '`sub`.`calling_name`', 'dt' => 'calling_name', 'field' => 'calling_name', 'visible' => false),
    array('db' => '`sub`.`leave_type`', 'dt' => 'leave_type', 'field' => 'leave_type'),
    array('db' => '`sub`.`covering_emp_name`', 'dt' => 'covering_emp', 'field' => 'covering_emp_name'),
    array('db' => '`sub`.`dep_name`', 'dt' => 'dep_name', 'field' => 'dep_name'),
    array('db' => '`sub`.`leave_from`', 'dt' => 'leave_from', 'field' => 'leave_from'),
    array('db' => '`sub`.`leave_to`', 'dt' => 'leave_to', 'field' => 'leave_to'),
    array('db' => '`sub`.`half_short`', 'dt' => 'half_short', 'field' => 'half_short'),
    array('db' => '`sub`.`status`', 'dt' => 'status', 'field' => 'status'),
    array('db' => '`sub`.`reson`', 'dt' => 'reson', 'field' => 'reson'),
    array( 'db' => '`sub`.`approve_01`',           'dt' => 'approve_01',           'field' => 'approve_01' ),
    array( 'db' => '`sub`.`approve_02`',           'dt' => 'approve_02',           'field' => 'approve_02' ),
    array( 'db' => '`sub`.`leave_approv_person_2`','dt' => 'leave_approv_person_2','field' => 'leave_approv_person_2' ),
    array( 'db' => '`sub`.`approve_level`',        'dt' => 'approve_level',        'field' => 'approve_level' ),
    array( 'db' => '`sub`.`approve_total`',        'dt' => 'approve_total',        'field' => 'approve_total' ),
    array( 'db' => '`sub`.`my_level`',             'dt' => 'my_level',             'field' => 'my_level' ),
    array('db' => '`sub`.`emp_id`', 'dt' => 'employee_display', 'field' => 'emp_id', 
          'formatter' => function($d, $row) {
              $employee = (object)[
                  'emp_name_with_initial' => $row['emp_name_with_initial'],
                  'calling_name' => $row['calling_name'],
                  'emp_id' => $row['emp_id']
              ];
              
              return EmployeeHelper::getDisplayName($employee);
          }
    )
);

require('config.php');

// Detect APP_NAME from .env (fallback to POST app_name if needed)
$appName = '';
$envFile = __DIR__ . '/../../.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || strpos($trimmed, '#') === 0) {
            continue;
        }
        if (strpos($trimmed, 'APP_NAME=') === 0) {
            $appName = trim(substr($trimmed, 9), " \t\n\r\0\x0B\"'");
            break;
        }
    }
}
if ($appName === '' && !empty($_POST['app_name'])) {
    $appName = trim($_POST['app_name']);
}

$sql_details = array(
    'user' => $db_username,
    'pass' => $db_password,
    'db'   => $db_name,
    'host' => $db_host
);

require('ssp.customized.class.php');

$extraWhere = "1=1";

if (!empty($_POST['department'])) {
    $department = $_POST['department'];
    $extraWhere .= " AND `sub`.`dep_id` = '$department'";
}

$approverMode = false;
$approver = 0;
if (!empty($_POST['approver'])) {
    $approverMode = true;
    $approver = intval($_POST['approver']);

    if ($appName === 'OpmaHRM') {
        // Mirror APILeaveapproveController::GetApplyLeavelist for OpmaHRM:
        // 1) Sequence-based leaves: approve_total > 0, current user's sequence row is Pending,
        //    and no earlier approval_level is still Pending.
        // 2) Legacy leaves without sequence: approve_total IS NULL or 0, status = 'Pending',
        //    and two-stage approve_01 / approve_02 logic.
        $extraWhere .= " AND (
            (
                `sub`.`approve_total` > 0
                AND `sub`.`las_approval_status` = 'Pending'
                AND NOT EXISTS (
                    SELECT 1
                    FROM `leave_approval_sequence` AS `prev`
                    WHERE `prev`.`leave_id` = `sub`.`id`
                      AND `prev`.`approval_level` < `sub`.`my_level`
                      AND `prev`.`approval_status` = 'Pending'
                )
            )
            OR
            (
                (`sub`.`approve_total` IS NULL OR `sub`.`approve_total` = 0)
                AND `sub`.`status` = 'Pending'
                AND (
                    (`sub`.`leave_approv_person` = $approver AND (COALESCE(`sub`.`approve_01`, 0) != 1))
                    OR
                    (`sub`.`leave_approv_person_2` = $approver AND `sub`.`approve_01` = 1 AND (COALESCE(`sub`.`approve_02`, 0) != 1))
                )
            )
        )";
    } else {
        // Mirror GetApplyLeavelist two-stage approval logic:
        // Stage 1: logged-in user is the 1st approver and approve_01 not yet approved
        // Stage 2: logged-in user is the 2nd approver, approve_01 already done, approve_02 not yet approved
        $extraWhere .= " AND (
            (`sub`.`leave_approv_person` = $approver AND (COALESCE(`sub`.`approve_01`, 0) != 1))
            OR
            (`sub`.`leave_approv_person_2` = $approver AND `sub`.`approve_01` = 1 AND (COALESCE(`sub`.`approve_02`, 0) != 1))
        )";
    }
}

if (!empty($_POST['location'])) {
    $location = $_POST['location'];
    $extraWhere .= " AND `sub`.`location_id` = '$location'";
}
if (!empty($_POST['from_date']) && !empty($_POST['to_date'])) {
    $from_date = $_POST['from_date'];
    $to_date = $_POST['to_date'];
    $extraWhere .= " AND `sub`.`leave_from` BETWEEN '$from_date' AND '$to_date'";
}

$joinQuery = "FROM (
    SELECT 
        `leaves`.`id`,
        `leaves`.`emp_id`,
        `e`.`emp_name_with_initial`,
        `e`.`calling_name`,
        `e`.`emp_company`,
        `e`.`emp_department` AS `dep_id`,
        `e`.`emp_location` AS `location_id`,
        `leave_types`.`leave_type`,
        `ec`.`emp_name_with_initial` AS `covering_emp_name`,
        `departments`.`name` AS `dep_name`,
        `leaves`.`leave_from`,
        `leaves`.`leave_to`,
        `leaves`.`half_short`,
        `leaves`.`status`,
        `leaves`.`reson`,
        `leaves`.`approve_01`,
        `leaves`.`approve_02`,
        `leaves`.`approve_level`,
        `leaves`.`approve_total`,
        `leaves`.`leave_approv_person`,
        `leaves`.`leave_approv_person_2`,
        `las`.`approval_level` AS `my_level`,
        `las`.`approval_status` AS `las_approval_status`
    FROM `leaves`
    LEFT JOIN `leave_approval_sequence` AS `las`
        ON `las`.`leave_id` = `leaves`.`id`
        AND `las`.`approver_emp_id` = $approver
    LEFT JOIN `leave_types` ON `leaves`.`leave_type` = `leave_types`.`id`
    LEFT JOIN `employees` AS `ec` ON `leaves`.`emp_covering` = `ec`.`emp_id`
    LEFT JOIN `employees` AS `e` ON `leaves`.`emp_id` = `e`.`emp_id`
    LEFT JOIN `branches` ON `e`.`emp_location` = `branches`.`id`
    LEFT JOIN `departments` ON `e`.`emp_department` = `departments`.`id`
) AS `sub`";

// new filter based on user access rights
$userId = UserHelper::getLoggedInUserId();
if ($userId && !$approverMode) {
    $mysqli = new mysqli($db_host, $db_username, $db_password, $db_name);
    
    if ($mysqli->connect_error) {
        echo json_encode(['error' => 'Database connection failed']);
        exit;
    }
    
      $companyIds = [];
       $branchIds = [];
        $companyQuery = "SELECT company_id, branch_id FROM user_has_companies WHERE user_id = ?";
        $stmt = $mysqli->prepare($companyQuery);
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
        
        if (!empty($companyIds)) {
            $companyIdsList = implode(',', array_map('intval', $companyIds));
            $extraWhere .= " AND `sub`.`emp_company` IN ($companyIdsList)";
        }

        if (!empty($branchIds)) {
            $branchIdsList = implode(',', array_map('intval', $branchIds));
            $extraWhere .= " AND `sub`.`location_id` IN ($branchIdsList)";
        }
    $accessibleEmployeeIds = UserHelper::getAccessibleEmployeeIds($userId, $mysqli);

    if (!empty($accessibleEmployeeIds)) {
        $empIds = implode(',', array_map('intval', $accessibleEmployeeIds));
        $extraWhere .= " AND sub.emp_id IN ($empIds)";
    } else {
        $extraWhere .= " AND 1 = 0";
    }
    $mysqli->close();
}
// end of new filter

try {
    echo json_encode(
        SSP::simple($_POST, $sql_details, $table, $primaryKey, $columns, $joinQuery, $extraWhere)
    );
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}

?>