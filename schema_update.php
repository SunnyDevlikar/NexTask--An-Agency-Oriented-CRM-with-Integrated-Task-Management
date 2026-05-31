<?php
// Database configuration
$host = 'localhost';
$username = 'root';
$password = '';
$database = 'crm_pro';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$database", $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    
    // Check if branch column exists in users table
    $result = $pdo->query("SHOW COLUMNS FROM users LIKE 'branch'");
    
    if ($result->rowCount() == 0) {
        // Add branch field to users table
        $pdo->exec("ALTER TABLE users ADD COLUMN branch VARCHAR(100) DEFAULT 'Head Office' AFTER role");
        echo "✓ Branch field added to users table successfully<br>";
    } else {
        echo "✓ Branch field already exists in users table<br>";
    }
    
    // Check if walk_in field exists in leads table
    $result = $pdo->query("SHOW COLUMNS FROM leads LIKE 'walk_in'");
    
    if ($result->rowCount() == 0) {
        // Add walk_in field to leads table
        $pdo->exec("ALTER TABLE leads ADD COLUMN walk_in BOOLEAN DEFAULT FALSE AFTER source");
        echo "✓ Walk-in field added to leads table successfully<br>";
    } else {
        echo "✓ Walk-in field already exists in leads table<br>";
    }
    
    // Update campaign foreign key to cascade delete leads
    try {
        // Dynamically find the existing foreign key constraint for campaign_id
        $stmt = $pdo->query("
            SELECT CONSTRAINT_NAME 
            FROM information_schema.KEY_COLUMN_USAGE 
            WHERE TABLE_SCHEMA = DATABASE() 
              AND TABLE_NAME = 'leads' 
              AND COLUMN_NAME = 'campaign_id'
              AND REFERENCED_TABLE_NAME = 'campaigns'
        ");
        $fk_name = $stmt->fetchColumn();
        
        if ($fk_name) {
            $pdo->exec("ALTER TABLE leads DROP FOREIGN KEY `$fk_name`");
        }
        
        $pdo->exec("ALTER TABLE leads ADD CONSTRAINT leads_ibfk_campaign FOREIGN KEY (campaign_id) REFERENCES campaigns (id) ON DELETE CASCADE");
        echo "✓ Updated campaign foreign key to CASCADE delete leads<br>";
    } catch (PDOException $e) {
        echo "ℹ️ Campaign foreign key update notice: " . $e->getMessage() . "<br>";
    }
    
    // Update leads status ENUM
    try {
        $pdo->exec("ALTER TABLE leads MODIFY COLUMN status ENUM('new', 'contacted', 'qualified', 'proposal_sent', 'hot', 'warm', 'cold', 'converted', 'lost') DEFAULT 'new'");
        echo "✓ Updated leads.status ENUM to include hot, warm, cold, and proposal_sent<br>";
    } catch (PDOException $e) {
        echo "ℹ️ Status ENUM update notice: " . $e->getMessage() . "<br>";
    }
    
    // Create notifications table
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            title VARCHAR(255) NOT NULL,
            message TEXT NOT NULL,
            is_read BOOLEAN DEFAULT FALSE,
            link VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_user_read (user_id, is_read)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
        echo "✓ Notifications table checked/created successfully<br>";
    } catch (PDOException $e) {
        echo "ℹ️ Notifications table notice: " . $e->getMessage() . "<br>";
    }

    echo "<br>✓ Database schema updated successfully!";
    
    echo "<br><br><h3>Maintenance Options</h3>";
    echo "<p>If you still see data on your dashboards after deleting campaigns, it is because those leads became 'orphans' (unassigned to any campaign) before the cascade rules were fully applied.</p>";
    echo "<a href='?wipe_leads=1' style='background:red;color:white;padding:10px 15px;text-decoration:none;border-radius:5px;display:inline-block;' onclick=\"return confirm('Are you sure? This will completely delete ALL leads from the CRM.')\">Wipe All Leads & Start Fresh</a><br><br>";

    if (isset($_GET['wipe_leads']) && $_GET['wipe_leads'] == '1') {
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
        $pdo->exec("TRUNCATE TABLE leads");
        $pdo->exec("TRUNCATE TABLE lead_activities");
        $pdo->exec("TRUNCATE TABLE lead_custom_data");
        try { $pdo->exec("TRUNCATE TABLE lead_assignments"); } catch (Exception $e) {}
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
        echo "<strong>✓ All leads and related data have been completely wiped! Your dashboards will now show 0.</strong><br>";
    }

} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>
