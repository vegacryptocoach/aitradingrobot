<?php
session_start();

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    session_destroy();
    header("Location: admin.php");
    exit();
}

// --- Database Configuration (VERIFY THESE CREDENTIALS) ---
$servername = "localhost";
$username = "root";
$password = ""; 
$dbname = "mywebsite"; 

// Establish database connection
$conn = new mysqli($servername, $username, $password, $dbname);

// --- CRITICAL ERROR CHECKING FOR WHITE SCREEN ISSUE ---
if ($conn->connect_error) {
    die("
        <!DOCTYPE html>
        <html lang=\"en\">
        <head>
            <meta charset=\"UTF-8\">
            <title>Database Error</title>
            <script src=\"https://cdn.tailwindcss.com\"></script>
            <style>
                body { font-family: sans-serif; background-color: #f8f8f8; padding: 20px; }
                .error-box { background-color: #fef2f2; border: 1px solid #fca5a5; color: #b91c1c; padding: 20px; border-radius: 8px; max-width: 600px; margin: 50px auto; }
            </style>
        </head>
        <body>
            <div class=\"error-box\">
                <h1 style=\"font-weight: bold; font-size: 1.5rem; margin-bottom: 10px;\">FATAL DATABASE CONNECTION ERROR</h1>
                <p>The system failed to connect to the database <strong>'{$dbname}'</strong>.</p>
                <p><strong>Reason:</strong> {$conn->connect_error}</p>
                <p><strong>Action Required:</strong> Please verify the \$servername, \$username, \$password, and \$dbname variables in the PHP file are absolutely correct.</p>
            </div>
        </body>
        </html>
    ");
}
// --------------------------------------------------------

$message = "";
$matchingUsers = [];
$availableRanks = []; // Stores rank data from the 'ranks' table

// Function to safely output HTML attributes
function h($s) {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

// ====================================================================
// NEW: COMMISSION CONFIGURATION MANAGEMENT
// ====================================================================
// Handles insertion and update of commission_rate in commission_config table
// Using actions: save_commission, update_commission

// Fetch current commission data for display (used below in the HTML)
$commissionConfig = null;
$commissionSql = "SELECT id, commission_rate FROM commission_config LIMIT 1";
$commissionResult = $conn->query($commissionSql);
if ($commissionResult && $commissionResult->num_rows > 0) {
    $commissionConfig = $commissionResult->fetch_assoc();
}

// Handle commission form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && ($_POST['action'] === 'save_commission' || $_POST['action'] === 'update_commission')) {
    // sanitize and parse
    $rate_raw = $_POST['commission_rate'] ?? '';
    // allow decimals, cast to float
    $rate = is_numeric($rate_raw) ? floatval($rate_raw) : null;

    if ($rate === null) {
        $message .= "Error: Invalid commission rate provided.<br>";
    } else {
        if ($_POST['action'] === 'save_commission') {
            // Check if there already is a row (we expect at most one)
            $checkStmt = $conn->prepare("SELECT id FROM commission_config LIMIT 1");
            if ($checkStmt) {
                $checkStmt->execute();
                $checkRes = $checkStmt->get_result();
                if ($checkRes && $checkRes->num_rows > 0) {
                    // There is already a record; instruct to use update instead
                    $message .= "Record already exists — use Edit to update the commission rate.<br>";
                } else {
                    $insertStmt = $conn->prepare("INSERT INTO commission_config (commission_rate) VALUES (?)");
                    if ($insertStmt) {
                        $insertStmt->bind_param("d", $rate);
                        if ($insertStmt->execute()) {
                            $message .= "✅ Commission rate saved successfully!<br>";
                        } else {
                            $message .= "Error saving commission: " . h($insertStmt->error) . "<br>";
                        }
                        $insertStmt->close();
                    } else {
                        $message .= "Error preparing insert statement: " . h($conn->error) . "<br>";
                    }
                }
                $checkStmt->close();
            } else {
                $message .= "Error checking existing commission records: " . h($conn->error) . "<br>";
            }
        } elseif ($_POST['action'] === 'update_commission') {
            $commission_id = isset($_POST['commission_id']) ? intval($_POST['commission_id']) : 0;
            if ($commission_id > 0) {
                $updateStmt = $conn->prepare("UPDATE commission_config SET commission_rate = ? WHERE id = ?");
                if ($updateStmt) {
                    $updateStmt->bind_param("di", $rate, $commission_id);
                    if ($updateStmt->execute()) {
                        if ($updateStmt->affected_rows >= 0) {
                            $message .= "✅ Commission rate updated successfully!<br>";
                        } else {
                            $message .= "No changes made to commission rate.<br>";
                        }
                    } else {
                        $message .= "Error updating commission: " . h($updateStmt->error) . "<br>";
                    }
                    $updateStmt->close();
                } else {
                    $message .= "Error preparing update statement: " . h($conn->error) . "<br>";
                }
            } else {
                $message .= "Invalid commission ID supplied for update.<br>";
            }
        }
    }

    // refresh commission data after insert/update so the form shows latest value
    $commissionResult = $conn->query($commissionSql);
    if ($commissionResult && $commissionResult->num_rows > 0) {
        $commissionConfig = $commissionResult->fetch_assoc();
    } else {
        $commissionConfig = null;
    }
}

// ====================================================================
// A. RANK CONFIGURATION MANAGEMENT (Add/Edit/Delete Ranks)
// ====================================================================

// --- 1. Add New Rank ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_rank') {
    $rankName = trim($_POST['rank_name']); 
    $conditionText = trim($_POST['condition_text']); 
    $monthlySalary = floatval($_POST['monthly_salary']); 

    if (!empty($rankName)) {
        $sql = "INSERT INTO ranks (rank_name, condition_text, monthly_salary) VALUES (?, ?, ?)";
        $stmt = $conn->prepare($sql);

        if ($stmt === false) {
             $message = "Error preparing SQL statement for rank insertion: " . h($conn->error);
        } else {
            $stmt->bind_param("ssd", $rankName, $conditionText, $monthlySalary); 
            if ($stmt->execute()) {
                $message = "New rank '{$rankName}' saved successfully!";
            } else {
                $errorMessage = $stmt->error;
                if (strpos($errorMessage, 'Duplicate entry') !== false && strpos($errorMessage, 'for key \'PRIMARY\'') !== false) {
                    $message = "CRITICAL ERROR: Failed to save rank. **The 'ranks' table's ID column has a conflict.** Please ensure the 'id' column is set to AUTO_INCREMENT and clear any conflicting rows.";
                } elseif (strpos($errorMessage, 'Duplicate entry') !== false && strpos(strtoupper($errorMessage), 'FOR KEY \'RANK_NAME\'') !== false) {
                     $message = "Error adding rank: Rank name '{$rankName}' already exists. Please choose a unique name.";
                } else {
                     $message = "Error adding rank: " . h($errorMessage); 
                }
            }
            $stmt->close();
        }
    }
}

// --- 2. Update Existing Rank ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_rank_details') {
    $id = intval($_POST['edit_id']);
    $rankName = trim($_POST['edit_rank_name']);
    $conditionText = trim($_POST['edit_condition_text']);
    $monthlySalary = floatval($_POST['edit_monthly_salary']);

    if ($id > 0 && !empty($rankName)) {
        $sql = "UPDATE ranks SET rank_name = ?, condition_text = ?, monthly_salary = ? WHERE id = ?";
        $stmt = $conn->prepare($sql);
        
        if ($stmt === false) {
            $message = "Error preparing SQL statement for rank update: " . h($conn->error);
        } else {
            $stmt->bind_param("ssdi", $rankName, $conditionText, $monthlySalary, $id);
            if ($stmt->execute()) {
                $message = "Rank ID {$id} ('{$rankName}') updated successfully!";
            } else {
                $message = "Error updating rank: " . h($stmt->error);
            }
            $stmt->close();
        }
    } else {
        $message = "Error: Invalid rank ID or name provided for update.";
    }
}

// --- 3. Delete Rank ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_rank') {
    $id = intval($_POST['delete_id']);

    if ($id > 0) {
        $sql = "DELETE FROM ranks WHERE id = ?";
        $stmt = $conn->prepare($sql);

        if ($stmt === false) {
             $message = "Error preparing SQL statement for rank deletion: " . h($conn->error);
        } else {
            $stmt->bind_param("i", $id); 
            if ($stmt->execute()) {
                if ($stmt->affected_rows > 0) {
                    $message = "Rank (ID {$id}) deleted successfully!";
                } else {
                    $message = "Error: Rank ID {$id} not found.";
                }
            } else {
                $message = "Error deleting rank: " . h($stmt->error);
            }
            $stmt->close();
        }
    } else {
        $message = "Error: Invalid rank ID provided for deletion.";
    }
}


// ====================================================================
// B. MANUAL PROMOTION/DEMOTION - User Search/Update (Existing Logic)
// ====================================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'search_user') {
    $searchTerm = trim($_POST['search_term']);
    
    if (!empty($searchTerm)) {
        $sql = "SELECT username, rank FROM userdata WHERE username LIKE ? LIMIT 10";
        $stmt = $conn->prepare($sql);
        $searchParam = "%{$searchTerm}%"; 
        $stmt->bind_param("s", $searchParam);
        $stmt->execute();
        $result = $stmt->get_result();

        while ($row = $result->fetch_assoc()) {
            $matchingUsers[] = $row;
        }
        $stmt->close();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_rank') {
    $targetUsername = trim($_POST['target_username']);
    $newRank = trim($_POST['new_rank']); 

    if (!empty($targetUsername) && !empty($newRank)) {
        $sql = "UPDATE userdata SET rank = ? WHERE username = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ss", $newRank, $targetUsername);
        
        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                $message = "User '{$targetUsername}' successfully updated to rank: '{$newRank}'.";
            } else {
                $message = "User '{$targetUsername}' rank is already '{$newRank}' or user not found.";
            }
        } else {
            $message = "Error updating rank: " . h($stmt->error);
        }
        $stmt->close();
    } else {
        $message = "Error: Missing target username or new rank.";
    }
}


// ====================================================================
// C. DATA FETCHING (For Display)
// ====================================================================

// Fetch available ranks. CRITICAL: Fetching 'id' now to enable Edit/Delete
$sql_ranks = "SELECT id, rank_name, condition_text, monthly_salary FROM ranks ORDER BY monthly_salary DESC";
$result_ranks = $conn->query($sql_ranks);

if ($result_ranks) {
    if ($result_ranks->num_rows > 0) {
        while($row = $result_ranks->fetch_assoc()) {
            // Store the ID which is needed for deleting/editing
            $availableRanks[] = [
                'id' => intval($row['id']), // Must ensure ID is an integer
                'rank_name' => h($row['rank_name']),
                'promotion_condition' => h($row['condition_text'] ?? 'N/A'),
                'monthly_reward' => floatval($row['monthly_salary'] ?? 0.00)
            ];
        }
    }
} else {
    // If there is a database error, this message will display. No fallback ranks added.
    $message = "Database Error (Rank Configuration): Could not read from the 'ranks' table. Please check if the table exists and has 'id', 'rank_name', 'condition_text', and 'monthly_salary' columns. SQL Error: " . h($conn->error);
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Referral Management</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap');
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f8f8f8; 
            color: #1f2937; 
        }
        .container {
            /* Full width on mobile, max width on desktop */
            width: 100%;
            max-width: 1000px; 
            margin: 2rem auto;
            padding: 0 1rem; /* Added padding for mobile edges */
        }
        .card {
            background-color: #ffffff; 
            border-radius: 0.75rem;
            padding: 1.5rem; /* Slightly reduced padding for mobile */
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            border: 1px solid #e5e7eb;
        }
        .input-style {
            @apply w-full p-3 rounded-lg bg-gray-50 border border-gray-300 text-gray-800 placeholder-gray-400 focus:ring-green-500 focus:border-green-500 transition duration-150;
        }
        
        /* --- GREEN BUTTON STYLES --- */
        
        /* Primary/Main Action Button (e.g., Save New Rank, Search User, Save User Rank) */
        .btn-primary, .btn-promote {
            @apply bg-green-600 hover:bg-green-700 text-white font-bold py-3 px-6 rounded-lg transition duration-300 shadow-md shadow-green-600/30;
        }
        /* Neutral/Cancel Button (Used in Modals) - Light green for contrast */
        .btn-secondary {
            @apply bg-green-200 hover:bg-green-300 text-green-800 font-medium py-2 px-4 rounded-lg transition duration-150 shadow-sm;
        }
        /* Inline table action button - Edit - Medium green */
        .btn-edit-inline {
            @apply bg-green-500 hover:bg-green-600 text-white font-medium py-1 px-3 rounded-md transition duration-150 shadow-sm text-xs md:text-sm;
        }
        /* Inline table action button - Delete - Dark green for contrast with other green buttons */
        .btn-delete-inline {
            @apply bg-green-900 hover:bg-green-800 text-white font-medium py-1 px-3 rounded-md transition duration-150 shadow-sm text-xs md:text-sm;
        }
        /* Delete Confirmation Button in Modal - Dark green */
        .btn-delete-confirm {
             @apply bg-green-900 hover:bg-green-800 text-white font-bold py-2 px-4 rounded-lg transition duration-300;
        }
        
        /* --- END GREEN BUTTON STYLES --- */

        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.5);
            display: flex;
            justify-content: center;
            align-items: center;
            z-index: 50;
        }
        .modal-content {
            background-color: #ffffff; 
            padding: 2rem;
            border-radius: 1rem;
            max-width: 400px;
            width: 90%;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
        }
        /* Mobile-specific adjustments for the Ranks table */
        @media (max-width: 767px) {
            .table-responsive {
                overflow-x: auto;
            }
            .table-responsive table {
                min-width: 600px; /* Ensure table doesn't compress too much */
            }
            th, td {
                padding: 0.75rem 0.5rem; /* Smaller padding on mobile */
            }
            .rank-config-grid {
                grid-template-columns: 1fr; /* Stack inputs on mobile */
            }
            .rank-config-grid > div {
                 grid-column: span 1;
            }
            .rank-config-grid button {
                /* Ensure button takes full width on mobile */
                width: 100%; 
                padding-left: 1rem; 
                padding-right: 1rem;
            }
            .btn-primary, .btn-promote {
                 padding: 0.75rem 1.5rem; /* Adjust padding for mobile consistency */
            }
        }
    </style>
</head>
<body>

    <div class="container">
        <h1 class="text-3xl font-bold text-center mb-8 text-gray-900 md:text-4xl">Admin Referral Management</h1>

        <!-- Notification Message -->
        <?php if (!empty($message)): 
            $is_error = strpos($message, 'Error') !== false || strpos($message, 'failed') !== false || strpos($message, 'CRITICAL ERROR') !== false;
            $bg_color = $is_error ? 'bg-red-100 border-red-400' : 'bg-green-100 border-green-400';
            $text_color = $is_error ? 'text-red-700' : 'text-green-700';
        ?>
            <div class="<?php echo $bg_color; ?> border p-4 rounded-lg mb-8 text-center <?php echo $text_color; ?> font-medium">
                <?php echo h($message); ?>
            </div>
        <?php endif; ?>

        <!-- NEW: Commission Configuration Section -->
        <div class="card mb-8">
            <h2 class="text-2xl font-semibold mb-4 text-green-600">Commission Configuration</h2>

            <form method="POST" class="grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
                <?php
                    // Determine if a commission row exists to decide button/action
                    $hasCommission = !empty($commissionConfig);
                    $currentRate = $hasCommission ? $commissionConfig['commission_rate'] : '';
                    $commissionId = $hasCommission ? intval($commissionConfig['id']) : 0;
                ?>
                <input type="hidden" name="action" value="<?php echo $hasCommission ? 'update_commission' : 'save_commission'; ?>">
                <input type="hidden" name="commission_id" value="<?php echo $commissionId; ?>">
                
                <div class="md:col-span-2">
                    <label class="block text-gray-700 font-medium mb-1">Deposit Commission Rate (%)</label>
                    <input type="number" name="commission_rate" step="0.01" min="0" value="<?php echo h($currentRate); ?>" placeholder="e.g., 2.5" class="input-style" required>
                </div>

                <div class="flex md:justify-end">
                    <?php if ($hasCommission): ?>
                        <button type="submit" class="btn-primary py-3 px-6">Update Commission</button>
                    <?php else: ?>
                        <button type="submit" class="btn-primary py-3 px-6">Save Commission</button>
                    <?php endif; ?>
                </div>
            </form>

            <p class="mt-4 text-sm text-gray-500">Note: This single commission value is stored in <code>commission_config</code>. Use the Edit button above to update it.</p>
        </div>
        <!-- END Commission Configuration Section -->

        <!-- Rank Configuration Section -->
        <div class="card mb-10">
            <h2 class="text-2xl font-semibold mb-4 text-green-600">Set Promotion Ranks and Rewards</h2>
            
            <form method="POST" class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8 rank-config-grid">
                <input type="hidden" name="action" value="save_rank">
                
                <input type="text" name="rank_name" placeholder="Rank Name (e.g., Super Manager)" class="input-style md:col-span-2" required>
                <input type="text" name="condition_text" placeholder="Promotion Condition (e.g., 50 active referrals)" class="input-style md:col-span-1" required>
                
                <div class="flex items-center">
                    <span class="text-gray-500 mr-2">$</span>
                    <input type="number" name="monthly_salary" step="0.01" placeholder="Monthly Reward 0.00" class="input-style" required>
                </div>
                
                <!-- Save New Rank Button (Primary Green) -->
                <button type="submit" class="btn-primary md:col-span-4 py-3 px-6">Save New Rank</button>
            </form>

            <h3 class="text-xl font-medium mb-3 text-gray-700">Configured Ranks</h3>
            <div class="overflow-x-auto rounded-lg border border-gray-200 table-responsive">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="bg-gray-100 text-gray-600 uppercase tracking-wider">
                            <th class="text-left font-bold px-4 py-3">RANK NAME</th>
                            <th class="text-left font-bold px-4 py-3">CONDITION</th>
                            <th class="text-right font-bold px-4 py-3">MONTHLY REWARD</th>
                            <th class="text-center font-bold px-4 py-3">ACTIONS</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php if (empty($availableRanks)): ?>
                            <tr>
                                <td colspan="4" class="text-center text-gray-500 py-6">
                                    No ranks configured yet. Please add a rank above.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($availableRanks as $rank): ?>
                                <tr class="hover:bg-gray-50 transition duration-150">
                                    <td class="px-4 py-3 font-medium text-gray-800"><?php echo h($rank['rank_name']); ?></td>
                                    <td class="px-4 py-3 text-gray-600"><?php echo h($rank['promotion_condition']); ?></td>
                                    <td class="px-4 py-3 text-right text-green-600">$<?php echo h(number_format($rank['monthly_reward'], 2)); ?></td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        <!-- Edit Button (Medium Green) -->
                                        <button type="button" 
                                                onclick="openEditModal(
                                                    <?php echo $rank['id']; ?>, 
                                                    '<?php echo $rank['rank_name']; ?>', 
                                                    '<?php echo $rank['promotion_condition']; ?>', 
                                                    <?php echo $rank['monthly_reward']; ?>
                                                )"
                                                class="btn-edit-inline mr-1">
                                            Edit
                                        </button>
                                        <!-- Delete Button (Dark Green) -->
                                        <button type="button" 
                                                onclick="openDeleteModal(<?php echo $rank['id']; ?>, '<?php echo $rank['rank_name']; ?>')"
                                                class="btn-delete-inline">
                                            Delete
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Manual Promote/Demote Section -->
        <div class="card">
            <h2 class="text-2xl font-semibold mb-4 text-green-600">Manually Promote/Demote User</h2>
            
            <!-- User Search Form -->
            <form method="POST" class="flex flex-col md:flex-row gap-4 mb-6">
                <input type="hidden" name="action" value="search_user">
                <input type="text" name="search_term" placeholder="Enter username to search..." class="input-style flex-grow" required value="<?php echo h($_POST['search_term'] ?? ''); ?>">
                
                <!-- Search User Button (Primary Green) -->
                <button type="submit" class="btn-promote">Search User</button>
            </form>

            <!-- Matching Users Display -->
            <?php if (!empty($matchingUsers)): ?>
                <div class="mt-6">
                    <h3 class="text-xl font-medium mb-3 text-gray-700">Matching Users (<?php echo count($matchingUsers); ?>)</h3>
                    <div class="space-y-4">
                        <?php foreach ($matchingUsers as $user): ?>
                            <div class="flex flex-col md:flex-row items-start md:items-center justify-between p-4 bg-gray-50 rounded-lg border border-gray-200">
                                <div>
                                    <p class="text-lg font-semibold text-gray-800"><?php echo h($user['username']); ?></p>
                                    <p class="text-sm text-gray-500">Current Rank: <span class="font-medium text-amber-600"><?php echo h($user['rank'] ?? 'Standard'); ?></span></p>
                                </div>
                                <!-- Promote/Demote Button (Primary Green) -->
                                <button type="button" onclick="openPromoteModal('<?php echo h($user['username']); ?>', '<?php echo h($user['rank'] ?? 'Standard'); ?>')" 
                                        class="btn-promote mt-2 md:mt-0 py-2 px-4">
                                    Promote/Demote
                                </button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php elseif (isset($_POST['action']) && $_POST['action'] === 'search_user'): ?>
                 <p class="text-center text-gray-500 py-4">No users found matching "<?php echo h($_POST['search_term']); ?>"</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- 1. Promote/Demote User Modal -->
    <div id="promoteModal" class="modal-overlay hidden">
        <div class="modal-content">
            <h3 class="text-xl font-bold mb-4 text-gray-800">Update User Rank</h3>
            <p class="mb-4 text-gray-600">Target User: <span id="promoteModalUsername" class="font-semibold text-green-600"></span></p>
            <form id="updateRankForm" method="POST">
                <input type="hidden" name="action" value="update_rank">
                <input type="hidden" name="target_username" id="promoteModalTargetUsername">
                
                <label for="promote_new_rank" class="block text-gray-700 mb-2">Select New Rank</label>
                <select id="promote_new_rank" name="new_rank" class="input-style mb-6" required>
                    <?php 
                        if (empty($availableRanks)) {
                             echo "<option value=\"\" disabled selected>No ranks configured yet</option>";
                        } else {
                            foreach ($availableRanks as $rank) {
                                echo "<option value=\"".h($rank['rank_name'])."\">".h($rank['rank_name'])."</option>";
                            }
                        }
                    ?>
                </select>

                <div class="flex justify-end space-x-3">
                    <!-- Cancel Button (Secondary Light Green) -->
                    <button type="button" onclick="closeModal('promoteModal')" class="btn-secondary">Cancel</button>
                    <!-- Save User Rank Button (Primary Green) -->
                    <button type="submit" class="btn-promote py-2 px-4">Save User Rank</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 2. Edit Rank Modal -->
    <div id="editModal" class="modal-overlay hidden">
        <div class="modal-content max-w-lg">
            <h3 class="text-xl font-bold mb-4 text-gray-800">Edit Rank Details (<span id="editModalRankId"></span>)</h3>
            
            <form method="POST">
                <input type="hidden" name="action" value="update_rank_details">
                <input type="hidden" name="edit_id" id="edit_id">

                <div class="mb-4">
                    <label for="edit_rank_name" class="block text-gray-700 font-medium mb-1">Rank Name</label>
                    <input type="text" name="edit_rank_name" id="edit_rank_name" class="input-style" required>
                </div>

                <div class="mb-4">
                    <label for="edit_condition_text" class="block text-gray-700 font-medium mb-1">Promotion Condition</label>
                    <input type="text" name="edit_condition_text" id="edit_condition_text" class="input-style" required>
                </div>

                <div class="mb-6">
                    <label for="edit_monthly_salary" class="block text-gray-700 font-medium mb-1">Monthly Reward ($)</label>
                    <div class="flex items-center">
                        <span class="text-gray-500 mr-2">$</span>
                        <input type="number" name="edit_monthly_salary" id="edit_monthly_salary" step="0.01" class="input-style" required>
                    </div>
                </div>

                <div class="flex justify-end space-x-3">
                    <!-- Cancel Button (Secondary Light Green) -->
                    <button type="button" onclick="closeModal('editModal')" class="btn-secondary">Cancel</button>
                    <!-- Save Changes Button (Primary Green) -->
                    <button type="submit" class="btn-primary py-2 px-4">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 3. Delete Rank Confirmation Modal -->
    <div id="deleteModal" class="modal-overlay hidden">
        <div class="modal-content">
            <h3 class="text-xl font-bold mb-4 text-green-900">Confirm Deletion</h3>
            <p class="mb-6 text-gray-700">Are you sure you want to delete the rank: <strong id="deleteModalRankName"></strong>?</p>
            
            <form method="POST">
                <input type="hidden" name="action" value="delete_rank">
                <input type="hidden" name="delete_id" id="delete_id">
                
                <div class="flex justify-end space-x-3">
                    <!-- Cancel Button (Secondary Light Green) -->
                    <button type="button" onclick="closeModal('deleteModal')" class="btn-secondary">Cancel</button>
                    <!-- Delete Button (Dark Green) -->
                    <button type="submit" class="btn-delete-confirm">Yes, Delete Rank</button>
                </div>
            </form>
        </div>
    </div>
    

    <script>
        // Promote/Demote Modal Functions
        const promoteModal = document.getElementById('promoteModal');
        const promoteModalUsername = document.getElementById('promoteModalUsername');
        const promoteModalTargetUsername = document.getElementById('promoteModalTargetUsername');
        const promoteNewRankDropdown = document.getElementById('promote_new_rank');

        function openPromoteModal(username, currentRank) {
            promoteModalUsername.textContent = username;
            promoteModalTargetUsername.value = username;
            
            let selectedOption = Array.from(promoteNewRankDropdown.options).find(option => option.value === currentRank);
            if (selectedOption) {
                selectedOption.selected = true;
            } else {
                promoteNewRankDropdown.selectedIndex = 0; 
            }

            promoteModal.classList.remove('hidden');
        }

        // --- Edit Rank Modal Functions ---
        const editModal = document.getElementById('editModal');
        const editModalRankId = document.getElementById('editModalRankId');
        const editIdField = document.getElementById('edit_id');
        const editRankNameField = document.getElementById('edit_rank_name');
        const editConditionField = document.getElementById('edit_condition_text');
        const editMonthlySalaryField = document.getElementById('edit_monthly_salary');

        function openEditModal(id, name, condition, salary) {
            editModalRankId.textContent = `ID: ${id}`;
            editIdField.value = id;
            editRankNameField.value = name;
            editConditionField.value = condition;
            // Ensure salary is formatted correctly for the input field
            editMonthlySalaryField.value = parseFloat(salary).toFixed(2); 

            editModal.classList.remove('hidden');
        }

        // --- Delete Rank Modal Functions ---
        const deleteModal = document.getElementById('deleteModal');
        const deleteIdField = document.getElementById('delete_id');
        const deleteModalRankName = document.getElementById('deleteModalRankName');

        function openDeleteModal(id, name) {
            deleteIdField.value = id;
            deleteModalRankName.textContent = name;
            deleteModal.classList.remove('hidden');
        }


        // --- General Modal Functions ---
        function closeModal(modalId) {
            document.getElementById(modalId).classList.add('hidden');
        }
        
        // Close modal if user clicks outside
        document.querySelectorAll('.modal-overlay').forEach(modal => {
             modal.addEventListener('click', (e) => {
                if (e.target === modal) {
                    closeModal(modal.id);
                }
            });
        });
    </script>
</body>
</html>
<?php $conn->close(); ?>

