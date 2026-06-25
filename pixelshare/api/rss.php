<?php
// api/rss.php
header('Content-Type: application/rss+xml; charset=utf-8');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

$pdo = getDBConnection();
$baseURL = getBaseURL();

// Obtém as 20 fotos públicas mais recentes
$stmt = $pdo->query("
    SELECT f.*, u.username 
    FROM fotos f 
    JOIN utilizadores u ON f.dono_id = u.id 
    WHERE f.visibilidade = 'publico' 
    ORDER BY f.data_upload DESC 
    LIMIT 20
");
$photos = $stmt->fetchAll();

echo '<?xml version="1.0" encoding="UTF-8" ?>' . PHP_EOL;
?>
<rss version="2.0" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:atom="http://www.w3.org/2005/Atom">
<channel>
    <title>PixelShare - Galeria de Fotografias</title>
    <link><?php echo htmlspecialchars($baseURL); ?></link>
    <description>As últimas fotografias públicas carregadas no PixelShare.</description>
    <language>pt</language>
    <pubDate><?php echo date(DATE_RSS); ?></pubDate>
    <atom:link href="<?php echo htmlspecialchars($baseURL); ?>api/rss.php" rel="self" type="application/rss+xml" />
    
    <?php foreach ($photos as $photo): ?>
        <?php
        $photoId = (int)$photo['id'];
        $title = htmlspecialchars($photo['titulo']);
        $link = htmlspecialchars($baseURL . "pages/foto.php?id=" . $photoId);
        $imgUrl = htmlspecialchars($baseURL . "uploads/fotos/" . $photo['ficheiro']);
        $desc = htmlspecialchars($photo['descricao'] ?? '');
        $pubDate = date(DATE_RSS, strtotime($photo['data_upload']));
        $author = htmlspecialchars($photo['username']);
        ?>
        <item>
            <title><?php echo $title; ?></title>
            <link><?php echo $link; ?></link>
            <guid isPermaLink="true"><?php echo $link; ?></guid>
            <pubDate><?php echo $pubDate; ?></pubDate>
            <dc:creator><?php echo $author; ?></dc:creator>
            <description><![CDATA[
                <?php 
                $isVideo = in_array(strtolower(pathinfo($photo['ficheiro'], PATHINFO_EXTENSION)), ['mp4', 'webm']);
                if ($isVideo) {
                    echo '<p><strong>Vídeo:</strong> O seu leitor RSS pode não suportar vídeos embutidos.</p>';
                    echo '<p><video src="' . $imgUrl . '" controls style="max-width: 450px; border-radius: 8px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); margin-bottom: 12px; display: block;"></video></p>';
                } else {
                    echo '<p><img src="' . $imgUrl . '" alt="' . $title . '" style="max-width: 450px; border-radius: 8px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); margin-bottom: 12px; display: block;" /></p>';
                }
                ?>
                <p><?php echo nl2br($desc); ?></p>
            ]]></description>
        </item>
    <?php endforeach; ?>
</channel>
</rss>
