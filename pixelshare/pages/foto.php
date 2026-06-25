<?php
// pages/foto.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

$pdo = getDBConnection();
$translations = getTranslations();
$userId = getLoggedInUserId();

$photoId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Carrega as configurações (como a chave do Google Maps)
$stmtConfig = $pdo->query("SELECT chave, valor FROM configuracoes");
$configs = $stmtConfig->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
$googleMapsKey = $configs['google_maps_key'] ?? '';

// 1. Carrega os detalhes da foto, incluindo o username do dono
$stmt = $pdo->prepare("
    SELECT f.*, u.username 
    FROM fotos f 
    JOIN utilizadores u ON f.dono_id = u.id 
    WHERE f.id = ?
");
$stmt->execute([$photoId]);
$photo = $stmt->fetch();

if (!$photo) {
    header("Location: ../index.php");
    exit();
}

// 2. Verifica permissões de acesso (se privada, apenas o dono pode aceder)
if ($photo['visibilidade'] === 'privado' && (int)$photo['dono_id'] !== $userId) {
    http_response_code(403);
    die("Acesso Negado: Esta fotografia é privada e não lhe pertence.");
}

$file = htmlspecialchars($photo['ficheiro']);
$title = htmlspecialchars($photo['titulo']);
$desc = htmlspecialchars($photo['descricao'] ?? '');
$author = htmlspecialchars($photo['username']);
$uploadDate = date('d-m-Y H:i', strtotime($photo['data_upload']));
$lat = $photo['latitude'];
$lon = $photo['longitude'];

// 3. Carrega tags da foto
$tagsStmt = $pdo->prepare("SELECT tag FROM tags WHERE foto_id = ?");
$tagsStmt->execute([$photoId]);
$tags = $tagsStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

// 4. Carrega categorias associadas à foto
$catsStmt = $pdo->prepare("
    SELECT c.nome, c.tipo 
    FROM categorias c 
    JOIN foto_categorias fc ON c.id = fc.categoria_id 
    WHERE fc.foto_id = ?
");
$catsStmt->execute([$photoId]);
$categories = $catsStmt->fetchAll() ?: [];

// 5. Tenta extrair dados EXIF diretamente da imagem guardada no disco
$exifData = [];
$imgPath = __DIR__ . "/../uploads/fotos/" . $photo['ficheiro'];
$ext = strtolower(pathinfo($photo['ficheiro'], PATHINFO_EXTENSION));
$isImage = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp']);

if ($isImage && file_exists($imgPath)) {
    $rawExif = @exif_read_data($imgPath);
    if ($rawExif) {
        $exifData = [
            'camera' => $rawExif['Model'] ?? $rawExif['Make'] ?? null,
            'exposure' => $rawExif['ExposureTime'] ?? null,
            'aperture' => isset($rawExif['COMPUTED']['ApertureFNumber']) ? $rawExif['COMPUTED']['ApertureFNumber'] : ($rawExif['FNumber'] ?? null),
            'iso' => $rawExif['ISOSpeedRatings'] ?? null,
            'date' => $rawExif['DateTimeOriginal'] ?? null,
            'focal' => $rawExif['FocalLength'] ?? null
        ];
        
        // Formata distância focal se for fracionária
        if ($exifData['focal'] && strpos($exifData['focal'], '/') !== false) {
            $parts = explode('/', $exifData['focal']);
            if (count($parts) === 2 && (int)$parts[1] !== 0) {
                $exifData['focal'] = round((float)$parts[0] / (float)$parts[1], 1) . ' mm';
            }
        }
    }
}

// 6. Constrói URL de partilha nas redes sociais
$currentUrl = getBaseURL() . "pages/foto.php?id=" . $photoId;
$shareFacebook = "https://www.facebook.com/sharer/sharer.php?u=" . urlencode($currentUrl);
$shareTwitter = "https://twitter.com/intent/tweet?url=" . urlencode($currentUrl) . "&text=" . urlencode("Veja esta fotografia fantástica no PixelShare: " . $title);

require_once __DIR__ . '/../includes/header.php';
?>

<!-- Folha de estilos Leaflet (caso a chave do Google Maps esteja vazia, usamos Leaflet para ter um mapa local funcional instantaneamente!) -->
<?php if (empty($googleMapsKey) && !empty($lat) && !empty($lon)): ?>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<?php endif; ?>

<div class="row g-4">
    <!-- Secção Principal da Imagem (Esquerda) -->
    <div class="col-lg-8">
        <div class="card card-custom border-slate-800 bg-slate-900 overflow-hidden shadow mb-4">
            <div class="text-center bg-black py-2 position-relative">
                <?php if (in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), ['mp4', 'webm'])): ?>
                    <video src="../uploads/fotos/<?php echo $file; ?>" controls autoplay class="img-fluid max-h-600 rounded-1 w-100" style="max-height: 600px;"></video>
                <?php else: ?>
                    <img src="../uploads/fotos/<?php echo $file; ?>" alt="<?php echo $title; ?>" class="img-fluid max-h-600 rounded-1">
                <?php endif; ?>
            </div>
            
            <div class="card-body p-4">
                <div class="d-flex align-items-center justify-content-between mb-3 border-bottom border-slate-800 pb-3">
                    <div>
                        <h2 class="fw-bold text-white mb-1"><?php echo $title; ?></h2>
                        <p class="text-slate-400 small mb-0">
                            <?php echo htmlspecialchars(__('photo_by', 'Por')); ?> <strong class="text-indigo-400"><?php echo $author; ?></strong> 
                            &bull; <?php echo htmlspecialchars(__('photo_on', 'em')); ?> <?php echo $uploadDate; ?>
                        </p>
                    </div>
                    <div>
                        <?php if ($photo['visibilidade'] === 'privado'): ?>
                            <span class="badge bg-danger fs-6 py-2 px-3"><i class="bi bi-lock-fill me-1"></i><?php echo htmlspecialchars(__('photo_private', 'Privada')); ?></span>
                        <?php else: ?>
                            <span class="badge bg-success fs-6 py-2 px-3"><i class="bi bi-globe me-1"></i><?php echo htmlspecialchars(__('photo_public', 'Pública')); ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="mb-4">
                    <h5 class="text-white fw-bold mb-2">Descrição</h5>
                    <p class="text-slate-300"><?php echo !empty($desc) ? nl2br($desc) : '<em class="text-slate-500">Sem descrição fornecida.</em>'; ?></p>
                </div>

                <!-- Categorias e Tags -->
                <div class="d-flex flex-wrap gap-2 mb-2">
                    <?php foreach ($categories as $cat): ?>
                        <span class="badge bg-slate-800 text-slate-300 py-2 px-3 border border-slate-700">
                            <i class="bi bi-grid-fill text-indigo-500 me-1"></i><?php echo htmlspecialchars($cat['nome']); ?>
                        </span>
                    <?php endforeach; ?>
                </div>

                <div class="d-flex flex-wrap gap-1">
                    <?php foreach ($tags as $tag): ?>
                        <span class="badge bg-indigo-950 text-indigo-300 py-1.5 px-2.5 border border-indigo-900 rounded-pill">
                            <i class="bi bi-hash me-0.5"></i><?php echo htmlspecialchars($tag); ?>
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Barra Lateral de Metadados e Mapa (Direita) -->
    <div class="col-lg-4">
        <!-- Partilha Social -->
        <div class="card card-custom border-slate-800 bg-slate-900 shadow mb-4 p-3">
            <h6 class="fw-bold text-white mb-3"><i class="bi bi-share-fill text-indigo-500 me-2"></i><?php echo htmlspecialchars(__('share_title', 'Partilhar nas Redes Sociais')); ?></h6>
            <div class="d-flex gap-2">
                <a href="<?php echo $shareFacebook; ?>" target="_blank" class="btn btn-primary btn-sm flex-fill d-flex align-items-center justify-content-center gap-2">
                    <i class="bi bi-facebook fs-6"></i> Facebook
                </a>
                <a href="<?php echo $shareTwitter; ?>" target="_blank" class="btn btn-slate text-white border-slate-800 btn-sm flex-fill d-flex align-items-center justify-content-center gap-2">
                    <i class="bi bi-twitter-x fs-6"></i> Twitter/X
                </a>
            </div>
        </div>

        <!-- Dados EXIF -->
        <div class="card card-custom border-slate-800 bg-slate-900 shadow mb-4 p-3">
            <h6 class="fw-bold text-white mb-3"><i class="bi bi-cpu text-indigo-500 me-2"></i><?php echo htmlspecialchars(__('exif_details', 'Dados Técnicos (EXIF)')); ?></h6>
            <?php if (empty($exifData) || (!isset($exifData['camera']) && !isset($exifData['iso']))): ?>
                <p class="text-slate-500 small mb-0"><i class="bi bi-info-circle me-1"></i><?php echo htmlspecialchars(__('exif_none', 'Sem dados EXIF disponíveis.')); ?></p>
            <?php else: ?>
                <table class="table table-dark table-borderless table-sm small mb-0">
                    <tbody>
                        <?php if (!empty($exifData['camera'])): ?>
                            <tr>
                                <td class="text-slate-500 py-1" style="width: 40%;"><?php echo htmlspecialchars(__('exif_camera', 'Câmara')); ?>:</td>
                                <td class="text-white py-1"><?php echo htmlspecialchars($exifData['camera']); ?></td>
                            </tr>
                        <?php endif; ?>
                        <?php if (!empty($exifData['exposure'])): ?>
                            <tr>
                                <td class="text-slate-500 py-1"><?php echo htmlspecialchars(__('exif_exposure', 'Exposição')); ?>:</td>
                                <td class="text-white py-1"><?php echo htmlspecialchars($exifData['exposure']); ?>s</td>
                            </tr>
                        <?php endif; ?>
                        <?php if (!empty($exifData['aperture'])): ?>
                            <tr>
                                <td class="text-slate-500 py-1"><?php echo htmlspecialchars(__('exif_aperture', 'Abertura')); ?>:</td>
                                <td class="text-white py-1"><?php echo htmlspecialchars($exifData['aperture']); ?></td>
                            </tr>
                        <?php endif; ?>
                        <?php if (!empty($exifData['iso'])): ?>
                            <tr>
                                <td class="text-slate-500 py-1"><?php echo htmlspecialchars(__('exif_iso', 'ISO')); ?>:</td>
                                <td class="text-white py-1"><?php echo htmlspecialchars($exifData['iso']); ?></td>
                            </tr>
                        <?php endif; ?>
                        <?php if (!empty($exifData['focal'])): ?>
                            <tr>
                                <td class="text-slate-500 py-1"><?php echo htmlspecialchars(__('exif_focal', 'Distância Focal')); ?>:</td>
                                <td class="text-white py-1"><?php echo htmlspecialchars($exifData['focal']); ?></td>
                            </tr>
                        <?php endif; ?>
                        <?php if (!empty($exifData['date'])): ?>
                            <tr>
                                <td class="text-slate-500 py-1"><?php echo htmlspecialchars(__('exif_date', 'Data de Captura')); ?>:</td>
                                <td class="text-white py-1"><?php echo htmlspecialchars(date('d-m-Y H:i', strtotime($exifData['date']))); ?></td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <!-- Localização Geográfica / Mapa -->
        <?php if (!empty($lat) && !empty($lon)): ?>
            <div class="card card-custom border-slate-800 bg-slate-900 shadow p-3">
                <h6 class="fw-bold text-white mb-2"><i class="bi bi-geo-alt-fill text-indigo-500 me-2"></i><?php echo htmlspecialchars(__('geotag_title', 'Localização Geográfica')); ?></h6>
                <p class="text-slate-400 fs-7 mb-3"><?php echo htmlspecialchars(__('geotag_coords', 'Coordenadas')); ?>: <code><?php echo round($lat, 6); ?>, <?php echo round($lon, 6); ?></code></p>
                
                <!-- Contentor do Mapa -->
                <div id="map" class="rounded border border-slate-800 shadow-sm" style="height: 250px; width: 100%; background: #000;"></div>
            </div>
            
            <!-- Scripts de Inicialização de Mapa -->
            <?php if (!empty($googleMapsKey)): ?>
                <!-- Google Maps Loader -->
                <script>
                    function initMap() {
                        const coords = { lat: <?php echo (float)$lat; ?>, lng: <?php echo (float)$lon; ?> };
                        const map = new google.maps.Map(document.getElementById("map"), {
                            zoom: 13,
                            center: coords,
                            styles: [
                                { elementType: "geometry", stylers: [{ color: "#242f3e" }] },
                                { elementType: "labels.text.stroke", stylers: [{ color: "#242f3e" }] },
                                { elementType: "labels.text.fill", stylers: [{ color: "#746855" }] },
                                { featureType: "water", elementType: "geometry", stylers: [{ color: "#17263c" }] }
                            ]
                        });
                        new google.maps.Marker({
                            position: coords,
                            map: map,
                            title: "<?php echo $title; ?>"
                        });
                    }
                </script>
                <script src="https://maps.googleapis.com/maps/api/js?key=<?php echo htmlspecialchars($googleMapsKey); ?>&callback=initMap" async defer></script>
            <?php else: ?>
                <!-- Leaflet Fallback (Altamente fiável localmente sem Token) -->
                <script>
                    document.addEventListener("DOMContentLoaded", function() {
                        const lat = <?php echo (float)$lat; ?>;
                        const lon = <?php echo (float)$lon; ?>;
                        
                        const map = L.map('map').setView([lat, lon], 13);
                        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                            attribution: '&copy; OpenStreetMap contributors'
                        }).addTo(map);
                        
                        L.marker([lat, lon]).addTo(map)
                            .bindPopup("<b><?php echo $title; ?></b><br>Geotagged")
                            .openPopup();
                    });
                </script>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
