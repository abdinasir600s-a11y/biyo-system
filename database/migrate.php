<?php
/**
 * ============================================================================
 * BIYO SYSTEM - Migration Runner (migrate.php)
 * ============================================================================
 * 
 * Filekan wuxuu socodsiiyaa SQL migration file-ka (migration_001_clean.sql)
 * si loo abuuro dhammaan tables-ka database-ka.
 * 
 * SHAQADA:
 * 1. Migration SQL file-ka akhri
 * 2. Haddii duplicate content jiro, ka saar
 * 3. SQL statements u kala jar (split by ;)
 * 4. Statement kasta run-gareeyo
 * 5. Natiijooyinka soo bandhig
 * 
 * ISTICMAAL: Browser-kaaga ku fur: http://localhost/biyo-system/database/migrate.php
 * ============================================================================
 */
require_once __DIR__ . '/../config/database.php';

// ── MIGRATION FILE PATH ──
$sqlFile = __DIR__ . '/migration_001_clean.sql';
if (!file_exists($sqlFile)) {
    die('Migration file missing: migration_001_clean.sql');
}

// ── FILE CONTENT AKHRIS ──
$sql = file_get_contents($sqlFile);
if ($sql === false) {
    die('Failed to read migration file.');
}

try {
    // ── DUPLICATE CONTENT CHECK ──
    // Haddii migration file-ka uu labo jeer ku qoran yahay (khalad ah),
    // qaybta koowaad keliya isticmaal
    $marker = "SET NAMES utf8mb4;";
    $first = strpos($sql, $marker);
    if ($first !== false) {
        $second = strpos($sql, $marker, $first + strlen($marker));
        if ($second !== false) {
            $sql = substr($sql, 0, $second); // Koowaad keliya qaad
        }
    }

    // ── SQL STATEMENTS SPLIT ──
    // SQL file-ka u kala jar statements (semicolon + newline)
    $statements = preg_split('/;\s*\r?\n/', $sql);
    $executed = 0;

    // ── EXECUTE EACH STATEMENT ──
    foreach ($statements as $index => $statement) {
        $statement = trim($statement);
        if ($statement === '') {
            continue; // Empty statements ka bood
        }
        $pdo->exec($statement);
        $executed++;
    }

    // ── SUCCESS MESSAGE ──
    echo "Migration completed successfully. Statements executed: " . $executed;
} catch (PDOException $e) {
    // ── ERROR HANDLING ──
    // Statement-ka khaladka ka dhacay ayaa la muujiyaa
    $preview = isset($statement) ? substr(preg_replace('/\s+/', ' ', $statement), 0, 220) : 'N/A';
    echo "Migration failed at statement #" . (($index ?? 0) + 1) . ": " . $e->getMessage() . PHP_EOL;
    echo "Statement preview: " . $preview;
}
?>
