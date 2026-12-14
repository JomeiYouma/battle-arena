<?php
/** ADMIN_EXECUTE_SQL - Creates the team tables */

require_once __DIR__ . '/../../includes/autoload.php';

// Database connection
try {
    $pdo = new PDO('mysql:host=localhost;dbname=horus_arena;charset=utf8mb4', 'root', '');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Connexion BD échouée: " . $e->getMessage());
}

// Read and run the SQL file
$sqlFile = DATA_PATH . '/schema_teams.sql';
if (!file_exists($sqlFile)) {
    die("Fichier SQL non trouvé: $sqlFile");
}

$sqlContent = file_get_contents($sqlFile);

// Strip comments and split on ;
$statements = array_filter(
    array_map('trim', explode(';', $sqlContent)),
    fn($s) => !empty($s) && !str_starts_with(trim($s), '--')
);

echo "<h2>Exécution des scripts SQL</h2>";
echo "<ul>";

foreach ($statements as $statement) {
    try {
        $pdo->exec($statement);
        echo "<li><strong style='color: green;'>✅</strong> " . substr($statement, 0, 80) . "...</li>";
    } catch (PDOException $e) {
        echo "<li><strong style='color: orange;'>⚠️</strong> " . substr($statement, 0, 80) . "... - " . $e->getMessage() . "</li>";
    }
}

echo "</ul>";

// Check the created tables
echo "<h2>Vérification des Tables</h2>";
try {
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    echo "<strong>Tables créées:</strong><br>";
    foreach ($tables as $table) {
        echo "- <strong>" . htmlspecialchars($table) . "</strong><br>";
    }
    
    // Details of each new table
    foreach (['teams', 'team_members', 'team_combat_state'] as $table) {
        if (in_array($table, $tables)) {
            echo "<br><strong>Colonnes de $table:</strong><br>";
            $cols = $pdo->query("DESCRIBE $table")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($cols as $col) {
                echo "- {$col['Field']} ({$col['Type']}) " . ($col['Null'] === 'NO' ? '<strong>NOT NULL</strong>' : '') . "<br>";
            }
        }
    }

    // Check the columns added to match_queue
    echo "<br><strong>Colonnes de match_queue (check game_mode et team_id):</strong><br>";
    $cols = $pdo->query("DESCRIBE match_queue")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($cols as $col) {
        if (in_array($col['Field'], ['game_mode', 'team_id'])) {
            echo "✅ {$col['Field']} ({$col['Type']})<br>";
        }
    }

} catch (PDOException $e) {
    echo "Erreur lors de la vérification: " . $e->getMessage();
}

echo "<p><a href='javascript:history.back()'>← Retour</a></p>";
?>
