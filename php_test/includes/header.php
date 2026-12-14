<?php
/** HEADER - Page header template. Options: $pageTitle, $extraCss, $showMainTitle, $showUserBadge */

// Defaults
$pageTitle = $pageTitle ?? 'Horus Battle Arena';
$extraCss = $extraCss ?? [];
$showMainTitle = $showMainTitle ?? true;
$showUserBadge = $showUserBadge ?? true;

// Make sure the session is started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Load the autoloader if needed (for the User class)
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/autoload.php';
}

// Relative path to public/ from the calling file:
// [1] is the file that required the header ([0] is header.php itself)
$backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2);
$callerPath = $backtrace[1]['file'] ?? $backtrace[0]['file'] ?? __FILE__;
$callerDir = dirname($callerPath);
$publicPath = str_replace(BASE_PATH, '', PUBLIC_PATH);
$relativePath = '';

// Relative depth
$relativeFromCaller = str_replace(BASE_PATH, '', $callerDir);
$depth = substr_count($relativeFromCaller, DIRECTORY_SEPARATOR);
$relativePath = str_repeat('../', $depth) . ltrim($publicPath, '/\\');
$relativePath = rtrim($relativePath, '/\\') . '/';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle); ?></title>
    <link rel="icon" href="<?php echo $relativePath; ?>media/website/favicon.ico" type="image/x-icon">
    <link rel="stylesheet" href="<?php echo $relativePath; ?>css/style.css">
    <link rel="stylesheet" href="<?php echo $relativePath; ?>css/layout.css">
    <?php foreach ($extraCss as $css): ?>
    <link rel="stylesheet" href="<?php echo $relativePath; ?>css/<?php echo $css; ?>.css">
    <?php endforeach; ?>
</head>
<body>


<h1>Horus Battle Arena</h1>


<?php if ($showUserBadge && User::isLoggedIn()): ?>
<div class="user-badge">
    ⚔️ <?php echo htmlspecialchars(User::getCurrentUsername()); ?>
</div>
<?php endif; ?>
