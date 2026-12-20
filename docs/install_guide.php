<?php
include_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../dashboard/security.php';
gdpr_require_login('redirect');

$ui_lang = $_GET['lang'] ?? 'it';
$lang_file = __DIR__ . "/../languages/$ui_lang.json";
if (!file_exists($lang_file))
    $ui_lang = 'it';
$t = json_decode(file_get_contents(__DIR__ . "/../languages/$ui_lang.json"), true);
$guide = $t['guide'];
if (!isset($gdpr_version))
    $gdpr_version = trim((string) @file_get_contents(__DIR__ . '/../VERSION'));
?>
<!DOCTYPE html>
<html lang="<?php echo $ui_lang; ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $guide['title']; ?> - Madness GDPR</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&family=Oswald:wght@500;700&display=swap"
        rel="stylesheet">
    <style>
        :root {
            --bg: #0f172a;
            --card-bg: #1e293b;
            --accent: #f09100;
            --text: #f8fafc;
            --text-dim: #94a3b8;
            --code-bg: #000;
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--bg);
            color: var(--text);
            line-height: 1.6;
            margin: 0;
            padding: 40px 20px;
        }

        .container {
            max-width: 800px;
            margin: 0 auto;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: var(--accent);
            text-decoration: none;
            font-weight: 600;
        }

        header {
            text-align: center;
            margin-bottom: 50px;
        }

        header h1 {
            font-family: 'Oswald', sans-serif;
            text-transform: uppercase;
            font-size: 2.5rem;
            color: var(--accent);
            margin: 0;
        }

        .card {
            background: var(--card-bg);
            padding: 40px;
            border-radius: 16px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.3);
            border: 1px solid rgba(255, 255, 255, 0.05);
            margin-bottom: 30px;
        }

        h2 {
            font-family: 'Oswald', sans-serif;
            text-transform: uppercase;
            color: var(--accent);
            border-bottom: 2px solid var(--accent);
            padding-bottom: 10px;
            margin-top: 0;
            font-size: 1.4rem;
        }

        .step-number {
            display: inline-block;
            width: 30px;
            height: 30px;
            background: var(--accent);
            color: #000;
            border-radius: 50%;
            text-align: center;
            line-height: 30px;
            margin-right: 10px;
            font-weight: bold;
        }

        code {
            background: var(--code-bg);
            padding: 2px 6px;
            border-radius: 4px;
            font-family: monospace;
            color: #d1d5db;
            display: block;
            margin: 10px 0;
            padding: 15px;
            overflow-x: auto;
        }

        .note {
            background: rgba(240, 145, 0, 0.1);
            border-left: 4px solid var(--accent);
            padding: 15px;
            margin: 20px 0;
            font-size: 0.95rem;
        }

        footer {
            text-align: center;
            margin-top: 50px;
            font-size: 0.9rem;
            color: var(--text-dim);
        }
    </style>
</head>

<body>
    <div class="container">
        <a href="../dashboard/index.php?lang=<?php echo $ui_lang; ?>" class="back-link">←
            <?php echo $guide['back']; ?></a>

        <header>
            <h1><?php echo $guide['title']; ?></h1>
            <div class="note"
                style="border-color: #ef4444; background: rgba(239, 68, 68, 0.1); text-align: left; margin-top: 30px;">
                <strong><?php echo $guide['legal_disclaimer_title']; ?></strong>
                <?php echo $guide['legal_disclaimer_text']; ?>
            </div>
            <div class="note"
                style="border-color: #3b82f6; background: rgba(59, 130, 246, 0.1); text-align: left; margin-top: 15px;">
                <strong><?php echo $guide['pass_recovery_title']; ?></strong>
                <?php echo $guide['pass_recovery_text']; ?>
            </div>
        </header>

        <section class="card">
            <?php $gdpr_folder = basename(dirname(__DIR__)); ?>
            <h2><span class="step-number">1</span> <?php echo $guide['step1_title']; ?></h2>
            <p><?php echo $guide['step1_desc']; ?></p>
            <code>&lt;?php include_once __DIR__ . '/<?php echo $gdpr_folder; ?>/banner.php'; ?&gt;</code>
            <div class="note">
                <?php echo $guide['step1_note']; ?>
            </div>
        </section>

        <section class="card">
            <h2><span class="step-number">2</span> <?php echo $guide['step2_title']; ?></h2>
            <p><?php echo $guide['step2_desc']; ?></p>
            <code>&lt;?php include_once __DIR__ . '/<?php echo $gdpr_folder; ?>/policy.php'; ?&gt;</code>
            <div class="note">
                <?php echo $guide['step2_note']; ?>
                <br><br>
                <strong><?php echo $guide['step2_new_title']; ?></strong>
                <?php echo $guide['step2_new_text']; ?>
            </div>
        </section>

        <section class="card">
            <h2><span class="step-number">3</span> <?php echo $guide['step3_title']; ?></h2>
            <p><?php echo $guide['step3_desc']; ?></p>
            <ul>
                <li><?php echo $guide['step3_li1']; ?></li>
                <li><?php echo $guide['step3_li2']; ?></li>
            </ul>
            <div class="note" style="border-color: #ef4444; background: rgba(239, 68, 68, 0.1);">
                <?php echo $guide['step3_warn']; ?>
            </div>
        </section>

        <section class="card">
            <h2><span class="step-number">4</span> <?php echo $guide['step4_title']; ?></h2>
            <p><?php echo $guide['step4_desc']; ?></p>
            <code>body {<br>&nbsp;&nbsp;--gdpr-bg: #ffffff;<br>&nbsp;&nbsp;--gdpr-text: #1d1d1f;<br>&nbsp;&nbsp;--gdpr-primary: #yourcolor;<br>&nbsp;&nbsp;--gdpr-accent: #youraccent;<br>&nbsp;&nbsp;--gdpr-font: 'Your Font', sans-serif;<br>}</code>
        </section>

        <section class="card">
            <h2><span class="step-number">5</span> <?php echo $guide['step5_title']; ?></h2>
            <p><?php echo $guide['step5_desc']; ?></p>
            <code>&lt;script type="text/plain" data-category="marketing"&gt;<br>&nbsp;&nbsp;// ...<br>&lt;/script&gt;</code>
            <div class="note">
                <?php echo $guide['step5_note']; ?>
            </div>
        </section>

        <section class="card">
            <h2><span class="step-number">6</span> <?php echo $guide['step6_title']; ?></h2>
            <p><?php echo $guide['step6_desc']; ?></p>
            <div class="note" style="border-color: #10b981; background: rgba(16, 185, 129, 0.1);">
                <?php echo $guide['step6_dir']; ?> <code><?php echo $gdpr_folder; ?>/logs/</code> <br>
                <?php echo $guide['step6_chmod']; ?> <code>755</code> / <code>775</code><br>
                <?php echo $guide['step6_nginx']; ?> <code>location ^~ /<?php echo $gdpr_folder; ?>/logs/ { deny all; return 404; }</code>
            </div>
        </section>

        <!-- New Step 7: System Check -->
        <section class="card">
            <h2><span class="step-number">7</span> <?php echo $guide['step7_title']; ?></h2>
            <p><?php echo $guide['step7_desc']; ?></p>
            <div class="note" style="border-color: #3b82f6; background: rgba(59, 130, 246, 0.1);">
                <?php echo $guide['step7_note']; ?>
            </div>
        </section>

        <section class="card">
            <h2><span class="step-number">8</span> <?php echo $guide['step8_title']; ?></h2>
            <p><?php echo $guide['step8_desc']; ?></p>
            <code>&lt;script&gt;<br>&nbsp;&nbsp;window.dataLayer = window.dataLayer || [];<br>&nbsp;&nbsp;function gtag(){dataLayer.push(arguments);}<br>&nbsp;&nbsp;gtag('consent', 'default', {ad_storage: 'denied', ad_user_data: 'denied',<br>&nbsp;&nbsp;&nbsp;&nbsp;ad_personalization: 'denied', analytics_storage: 'denied', wait_for_update: 500});<br>&nbsp;&nbsp;window.MadnessGDPR = { floating_button: false, lang: 'it', privacy_url: '/privacy', theme: 'host' };<br>&lt;/script&gt;<br>&lt;script src="https://www.example.com/<?php echo $gdpr_folder; ?>/assets/js/embed.js" async&gt;&lt;/script&gt;</code>
            <div class="note">
                <?php echo $guide['step8_note']; ?>
            </div>
        </section>

        <section class="card">
            <h2><span class="step-number">9</span> <?php echo $guide['step9_title']; ?></h2>
            <p><?php echo $guide['step9_desc']; ?></p>
        </section>

        <footer>
            Madness GDPR Consent System<?php echo $gdpr_version !== '' ? ' v' . htmlspecialchars($gdpr_version) : ''; ?> - <?php echo $guide['manual_subtitle']; ?>
        </footer>
    </div>
</body>

</html>