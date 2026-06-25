<?php
// simpatizante/upload_lote.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';

// Proteção de Perfil
requireProfile(['simpatizante', 'administrador']);

$pdo = getDBConnection();
$translations = getTranslations();
$userId = getLoggedInUserId();

$errorMsg = '';
$successMsg = '';
$processedCount = 0;

/**
 * Função para converter coordenadas GPS EXIF fracionárias para Decimal Degrees
 */
if (!function_exists('getGPSDecimal')) {
    function getGPSDecimal($gps, $ref) {
        if (empty($gps) || empty($ref)) return null;
        
        $parts = array_map(function($part) {
            $p = explode('/', $part);
            if (count($p) === 2 && (float)$p[1] !== 0) {
                return (float)$p[0] / (float)$p[1];
            }
            return (float)$part;
        }, $gps);
        
        if (count($parts) !== 3) return null;
        
        $degrees = $parts[0];
        $minutes = $parts[1];
        $seconds = $parts[2];
        
        $decimal = $degrees + ($minutes / 60) + ($seconds / 3600);
        
        if ($ref === 'S' || $ref === 'W') {
            $decimal *= -1;
        }
        return $decimal;
    }
}

/**
 * Helper recursivo para apagar diretórios e ficheiros temporários
 */
function rrmdir($dir) {
    if (is_dir($dir)) {
        $objects = scandir($dir);
        foreach ($objects as $object) {
            if ($object !== "." && $object !== "..") {
                if (is_dir($dir . DIRECTORY_SEPARATOR . $object) && !is_link($dir . "/" . $object)) {
                    rrmdir($dir . DIRECTORY_SEPARATOR . $object);
                } else {
                    unlink($dir . DIRECTORY_SEPARATOR . $object);
                }
            }
        }
        rmdir($dir);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!class_exists('ZipArchive')) {
        $errorMsg = "A extensão PHP 'ZipArchive' não está ativada no seu servidor. Por favor, ative a extensão.";
    } elseif (!isset($_FILES['zipfile']) || $_FILES['zipfile']['error'] !== UPLOAD_ERR_OK) {
        $errorMsg = "Selecione um ficheiro ZIP válido para carregar.";
    } else {
        $file = $_FILES['zipfile'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        
        if ($ext !== 'zip' && $file['type'] !== 'application/zip' && $file['type'] !== 'application/x-zip-compressed') {
            $errorMsg = "Apenas ficheiros no formato ZIP (.zip) são válidos.";
        } else {
            $zip = new ZipArchive();
            $res = $zip->open($file['tmp_name']);
            
            if ($res === true) {
                $tempId = bin2hex(random_bytes(8));
                $tempExtractDir = __DIR__ . '/../uploads/fotos/tmp_lote_' . $tempId;
                mkdir($tempExtractDir, 0777, true);
                
                // Extrai o conteúdo do ZIP para a pasta temporária
                $zip->extractTo($tempExtractDir);
                $zip->close();
                
                $metaFile = $tempExtractDir . '/meta.xml';
                $photosToProcess = [];
                
                // 1. Caso EXISTA ficheiro meta.xml para mapear metadados
                if (file_exists($metaFile)) {
                    $xml = @simplexml_load_file($metaFile);
                    if ($xml) {
                        foreach ($xml->foto as $xmlFoto) {
                            $filename = (string)$xmlFoto->ficheiro;
                            $filePath = $tempExtractDir . '/' . $filename;
                            
                            if (file_exists($filePath) && !is_dir($filePath)) {
                                $categories = [];
                                if (isset($xmlFoto->categorias)) {
                                    foreach ($xmlFoto->categorias->categoria as $catName) {
                                        $categories[] = (string)$catName;
                                    }
                                }
                                
                                $photosToProcess[] = [
                                    'path' => $filePath,
                                    'filename' => $filename,
                                    'titulo' => (string)$xmlFoto->titulo ?: pathinfo($filename, PATHINFO_FILENAME),
                                    'descricao' => (string)$xmlFoto->descricao,
                                    'visibilidade' => (string)$xmlFoto->visibilidade === 'privado' ? 'privado' : 'publico',
                                    'latitude' => (string)$xmlFoto->latitude !== '' ? (float)$xmlFoto->latitude : null,
                                    'longitude' => (string)$xmlFoto->longitude !== '' ? (float)$xmlFoto->longitude : null,
                                    'categorias' => $categories,
                                    'tags' => (string)$xmlFoto->tags
                                ];
                            }
                        }
                    }
                } 
                
                // 2. Caso NÃO EXISTA meta.xml (Processa todas as imagens do ZIP de forma automática e extrai coordenadas EXIF)
                if (empty($photosToProcess)) {
                    $dirObjects = new RecursiveIteratorIterator(
                        new RecursiveDirectoryIterator($tempExtractDir),
                        RecursiveIteratorIterator::SELF_FIRST
                    );
                    
                    $allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'mp4', 'webm'];
                    foreach ($dirObjects as $obj) {
                        if ($obj->isFile()) {
                            $filePath = $obj->getPathname();
                            $filename = basename($filePath);
                            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                            
                            // Evita processar meta.xml ou ficheiros de sistema (como __MACOSX ou .DS_Store)
                            if (in_array($ext, $allowedExts) && strpos($filePath, '__MACOSX') === false && $filename[0] !== '.') {
                                $photosToProcess[] = [
                                    'path' => $filePath,
                                    'filename' => $filename,
                                    'titulo' => pathinfo($filename, PATHINFO_FILENAME),
                                    'descricao' => '',
                                    'visibilidade' => 'publico',
                                    'latitude' => null,
                                    'longitude' => null,
                                    'categorias' => [],
                                    'tags' => ''
                                ];
                            }
                        }
                    }
                }

                // 3. Processamento e inserção na BD de todas as imagens recolhidas
                if (!empty($photosToProcess)) {
                    $insertStmt = $pdo->prepare("
                        INSERT INTO fotos (titulo, descricao, ficheiro, visibilidade, dono_id, latitude, longitude) 
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");
                    $catSelectStmt = $pdo->prepare("SELECT id FROM categorias WHERE nome = ? LIMIT 1");
                    $catInsertStmt = $pdo->prepare("INSERT INTO foto_categorias (foto_id, categoria_id) VALUES (?, ?)");
                    $tagInsertStmt = $pdo->prepare("INSERT INTO tags (foto_id, tag) VALUES (?, ?)");
                    
                    foreach ($photosToProcess as $photoData) {
                        $extension = pathinfo($photoData['filename'], PATHINFO_EXTENSION);
                        $uniqueName = bin2hex(random_bytes(16)) . '.' . strtolower($extension);
                        $finalDest = __DIR__ . '/../uploads/fotos/' . $uniqueName;
                        
                        if (rename($photoData['path'], $finalDest)) {
                            $lat = $photoData['latitude'];
                            $lon = $photoData['longitude'];
                            
                            // Se as coordenadas não foram definidas no XML, lê do EXIF da imagem
                            if ($lat === null || $lon === null) {
                                $imgExts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                                if (in_array(strtolower($extension), $imgExts)) {
                                    $exif = @exif_read_data($finalDest);
                                    if ($exif) {
                                        if (!empty($exif['GPSLatitude']) && !empty($exif['GPSLatitudeRef']) && !empty($exif['GPSLongitude']) && !empty($exif['GPSLongitudeRef'])) {
                                            $lat = getGPSDecimal($exif['GPSLatitude'], $exif['GPSLatitudeRef']);
                                            $lon = getGPSDecimal($exif['GPSLongitude'], $exif['GPSLongitudeRef']);
                                        }
                                    }
                                }
                            }
                            
                            try {
                                $pdo->beginTransaction();
                                
                                // Insere foto
                                $insertStmt->execute([
                                    $photoData['titulo'],
                                    $photoData['descricao'],
                                    $uniqueName,
                                    $photoData['visibilidade'],
                                    $userId,
                                    $lat,
                                    $lon
                                ]);
                                $photoId = $pdo->lastInsertId();
                                
                                // Mapeamento de categorias
                                foreach ($photoData['categorias'] as $catName) {
                                    $catSelectStmt->execute([$catName]);
                                    $cat = $catSelectStmt->fetch();
                                    if ($cat) {
                                        $catInsertStmt->execute([$photoId, (int)$cat['id']]);
                                    }
                                }
                                
                                // Mapeamento de tags
                                if (!empty($photoData['tags'])) {
                                    $tagsArray = array_map('trim', explode(',', $photoData['tags']));
                                    $tagsArray = array_filter($tagsArray);
                                    foreach ($tagsArray as $tag) {
                                        $tagInsertStmt->execute([$photoId, $tag]);
                                    }
                                }
                                
                                $pdo->commit();
                                $processedCount++;
                            } catch (PDOException $e) {
                                $pdo->rollBack();
                                // Apaga o ficheiro final em caso de erro na BD
                                @unlink($finalDest);
                            }
                        }
                    }
                }
                
                // 4. Limpa e remove a pasta de extração temporária
                rrmdir($tempExtractDir);
                
                if ($processedCount > 0) {
                    $successMsg = "Processamento do lote concluído! Foram carregadas <strong>{$processedCount}</strong> fotografias com sucesso.";
                } else {
                    $errorMsg = "Nenhuma fotografia válida foi processada do ficheiro ZIP.";
                }
            } else {
                $errorMsg = "Falha ao abrir o ficheiro ZIP. Certifique-se de que o ficheiro não está corrompido.";
            }
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-8 col-lg-7">
        <div class="card card-custom border-slate-800 shadow-lg">
            <div class="card-body p-4 p-md-5">
                <div class="text-center mb-4">
                    <h3 class="fw-bold text-white mb-2"><i class="bi bi-file-zip text-indigo-500 me-2"></i><?php echo htmlspecialchars(__('upload_batch_title', 'Carregar em Lote')); ?></h3>
                    <p class="text-slate-400 small"><?php echo htmlspecialchars(__('upload_batch_help', 'Carregue um ficheiro ZIP com imagens e um ficheiro XML opcional para mapear títulos, tags e categorias.')); ?></p>
                </div>

                <?php if (!empty($errorMsg)): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <div class="small"><?php echo $errorMsg; ?></div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <?php if (!empty($successMsg)): ?>
                    <div class="alert alert-success text-center" role="alert">
                        <div><?php echo $successMsg; ?></div>
                    </div>
                    <div class="d-grid gap-2 mt-4">
                        <a href="minhas_fotos.php" class="btn btn-indigo"><?php echo htmlspecialchars(__('nav_my_photos', 'Ir para Minhas Fotos')); ?></a>
                        <a href="upload_lote.php" class="btn btn-outline-light">Carregar Novo Lote</a>
                    </div>
                <?php else: ?>

                    <form action="upload_lote.php" method="POST" enctype="multipart/form-data" class="needs-validation" novalidate>
                        <div class="mb-4">
                            <label for="zipfile" class="form-label text-slate-300">Selecionar Lote (Ficheiro ZIP)</label>
                            <input class="form-control bg-slate-950 border-slate-800 text-white" type="file" id="zipfile" name="zipfile" accept=".zip" required>
                            <div class="form-text text-slate-500 small">Tamanho máximo recomendado: 30MB. Formato: .zip contendo fotos e opcionalmente um ficheiro <code>meta.xml</code>.</div>
                        </div>

                        <!-- Accordion com Instruções de Formato de Ficheiro XML -->
                        <div class="accordion accordion-dark mb-4 border border-slate-800 rounded overflow-hidden" id="instructionsAccordion">
                            <div class="accordion-item bg-slate-950 border-0">
                                <h2 class="accordion-header">
                                    <button class="accordion-button collapsed bg-slate-900 text-slate-300" type="button" data-bs-toggle="collapse" data-bs-target="#collapseInfo">
                                        <i class="bi bi-info-circle me-2"></i>Ver Exemplo de Ficheiro "meta.xml"
                                    </button>
                                </h2>
                                <div id="collapseInfo" class="accordion-collapse collapse" data-bs-parent="#instructionsAccordion">
                                    <div class="accordion-body bg-slate-950 text-slate-400 font-monospace small">
<pre class="mb-0 text-indigo-400" style="font-size: 11px;">
&lt;?xml version="1.0" encoding="UTF-8"?&gt;
&lt;galeria&gt;
  &lt;foto&gt;
    &lt;ficheiro&gt;foto1.jpg&lt;/ficheiro&gt;
    &lt;titulo&gt;Pôr do Sol Lindo&lt;/titulo&gt;
    &lt;descricao&gt;Vista incrível.&lt;/descricao&gt;
    &lt;visibilidade&gt;publico&lt;/visibilidade&gt;
    &lt;latitude&gt;38.71667&lt;/latitude&gt;
    &lt;longitude&gt;-9.13333&lt;/longitude&gt;
    &lt;categorias&gt;
      &lt;categoria&gt;Natureza&lt;/categoria&gt;
    &lt;/categorias&gt;
    &lt;tags&gt;sol, mar, verao&lt;/tags&gt;
  &lt;/foto&gt;
&lt;/galeria&gt;
</pre>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="d-grid mt-4">
                            <button type="submit" class="btn btn-indigo py-2 fw-semibold"><i class="bi bi-file-zip-fill me-2"></i>Extrair e Importar Lote</button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script src="<?php echo getBaseURL(); ?>assets/js/validation.js"></script>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
