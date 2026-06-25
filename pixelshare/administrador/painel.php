<?php
// administrador/painel.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

// Proteção de Perfil: Apenas administrador
requireProfile(['administrador']);

$pdo = getDBConnection();
$translations = getTranslations();

try {
    // 1. Total de Utilizadores
    $usersCount = $pdo->query("SELECT COUNT(*) FROM utilizadores")->fetchColumn();
    
    // 2. Total de Fotografias
    $photosCount = $pdo->query("SELECT COUNT(*) FROM fotos")->fetchColumn();
    
    // 3. Total de Categorias
    $catsCount = $pdo->query("SELECT COUNT(*) FROM categorias")->fetchColumn();
    
    // 4. Total de Subscrições
    $subsCount = $pdo->query("SELECT COUNT(*) FROM subscricoes")->fetchColumn();
    
    // 5. Últimos 5 utilizadores registados
    $recentUsersStmt = $pdo->query("SELECT username, email, perfil, ativo, data_registo FROM utilizadores ORDER BY data_registo DESC LIMIT 5");
    $recentUsers = $recentUsersStmt->fetchAll();
    
    // 6. Últimas 5 fotos carregadas
    $recentPhotosStmt = $pdo->query("
        SELECT f.titulo, f.ficheiro, f.visibilidade, f.data_upload, u.username 
        FROM fotos f 
        JOIN utilizadores u ON f.dono_id = u.id 
        ORDER BY f.data_upload DESC 
        LIMIT 5
    ");
    $recentPhotos = $recentPhotosStmt->fetchAll();
    
} catch (PDOException $e) {
    die("Erro ao carregar estatísticas: " . $e->getMessage());
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="row mb-4">
    <div class="col-12">
        <h3 class="fw-bold text-white mb-1"><i class="bi bi-speedometer2 text-indigo-500 me-2"></i><?php echo htmlspecialchars(__('admin_stats', 'Painel de Administração')); ?></h3>
        <p class="text-slate-400 small">Estatísticas gerais do PixelShare, controlo de utilizadores e definições de sistema.</p>
    </div>
</div>

<!-- Cartões de Estatísticas -->
<div class="row g-4 mb-5">
    <div class="col-sm-6 col-lg-3">
        <div class="card card-custom border-slate-800 bg-slate-900 p-4 shadow-sm h-100 position-relative overflow-hidden group">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <h6 class="text-slate-400 small fw-semibold uppercase mb-1"><?php echo htmlspecialchars(__('admin_total_users', 'Total de Utilizadores')); ?></h6>
                    <h2 class="fw-bold text-white mb-0"><?php echo (int)$usersCount; ?></h2>
                </div>
                <div class="fs-1 text-indigo-500 opacity-20"><i class="bi bi-people-fill"></i></div>
            </div>
            <a href="utilizadores.php" class="stretched-link"></a>
        </div>
    </div>
    
    <div class="col-sm-6 col-lg-3">
        <div class="card card-custom border-slate-800 bg-slate-900 p-4 shadow-sm h-100 position-relative overflow-hidden group">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <h6 class="text-slate-400 small fw-semibold uppercase mb-1"><?php echo htmlspecialchars(__('admin_total_photos', 'Total de Fotos')); ?></h6>
                    <h2 class="fw-bold text-white mb-0"><?php echo (int)$photosCount; ?></h2>
                </div>
                <div class="fs-1 text-emerald-500 opacity-20"><i class="bi bi-images"></i></div>
            </div>
            <a href="../index.php" class="stretched-link"></a>
        </div>
    </div>

    <div class="col-sm-6 col-lg-3">
        <div class="card card-custom border-slate-800 bg-slate-900 p-4 shadow-sm h-100 position-relative overflow-hidden group">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <h6 class="text-slate-400 small fw-semibold uppercase mb-1"><?php echo htmlspecialchars(__('admin_total_categories', 'Total de Categorias')); ?></h6>
                    <h2 class="fw-bold text-white mb-0"><?php echo (int)$catsCount; ?></h2>
                </div>
                <div class="fs-1 text-purple-500 opacity-20"><i class="bi bi-grid-fill"></i></div>
            </div>
            <a href="categorias.php" class="stretched-link"></a>
        </div>
    </div>

    <div class="col-sm-6 col-lg-3">
        <div class="card card-custom border-slate-800 bg-slate-900 p-4 shadow-sm h-100 position-relative overflow-hidden group">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <h6 class="text-slate-400 small fw-semibold uppercase mb-1">Subscrições Ativas</h6>
                    <h2 class="fw-bold text-white mb-0"><?php echo (int)$subsCount; ?></h2>
                </div>
                <div class="fs-1 text-warning-500 opacity-20"><i class="bi bi-bell-fill"></i></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Últimos Utilizadores Registados (Esquerda) -->
    <div class="col-lg-6">
        <div class="card card-custom border-slate-800 bg-slate-900 shadow-sm p-4 h-100">
            <div class="d-flex align-items-center justify-content-between mb-3">
                <h5 class="fw-bold text-white mb-0"><i class="bi bi-person-plus text-indigo-500 me-2"></i>Últimos Utilizadores</h5>
                <a href="utilizadores.php" class="btn btn-outline-slate text-white border-slate-800 btn-xs">Ver Todos</a>
            </div>
            
            <div class="table-responsive">
                <table class="table table-dark table-hover align-middle mb-0" style="--bs-table-bg: transparent; font-size: 13px;">
                    <thead>
                        <tr class="text-slate-400 border-slate-800">
                            <th scope="col">Username</th>
                            <th scope="col">Perfil</th>
                            <th scope="col">Estado</th>
                            <th scope="col" class="text-end">Registo</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentUsers as $ru): ?>
                            <tr class="border-slate-850">
                                <td class="fw-semibold text-white">
                                    <div><?php echo htmlspecialchars($ru['username']); ?></div>
                                    <div class="text-slate-500 small fs-9"><?php echo htmlspecialchars($ru['email']); ?></div>
                                </td>
                                <td><span class="badge bg-slate-800 text-slate-300"><?php echo htmlspecialchars($ru['perfil']); ?></span></td>
                                <td>
                                    <?php if ($ru['ativo']): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle py-0.5 px-2 rounded-pill fs-9">Ativo</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle py-0.5 px-2 rounded-pill fs-9">Pendente</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end text-slate-500 small"><?php echo date('d-m-Y', strtotime($ru['data_registo'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Últimos Uploads de Fotos (Direita) -->
    <div class="col-lg-6">
        <div class="card card-custom border-slate-800 bg-slate-900 shadow-sm p-4 h-100">
            <div class="d-flex align-items-center justify-content-between mb-3">
                <h5 class="fw-bold text-white mb-0"><i class="bi bi-images text-indigo-500 me-2"></i>Últimas Fotos</h5>
                <a href="../index.php" class="btn btn-outline-slate text-white border-slate-800 btn-xs">Ver Todas</a>
            </div>
            
            <div class="table-responsive">
                <table class="table table-dark table-hover align-middle mb-0" style="--bs-table-bg: transparent; font-size: 13px;">
                    <thead>
                        <tr class="text-slate-400 border-slate-800">
                            <th scope="col" style="width: 50px;">Foto</th>
                            <th scope="col">Título</th>
                            <th scope="col">Autor</th>
                            <th scope="col">Visibilidade</th>
                            <th scope="col" class="text-end">Upload</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentPhotos as $rp): ?>
                            <tr class="border-slate-850">
                                <td>
                                <?php if (in_array(strtolower(pathinfo($rp['ficheiro'], PATHINFO_EXTENSION)), ['mp4', 'webm'])): ?>
                                    <video src="../uploads/fotos/<?php echo htmlspecialchars($rp['ficheiro']); ?>" muted class="rounded object-fit-cover" style="width: 32px; height: 24px;"></video>
                                <?php else: ?>
                                    <img src="../uploads/fotos/<?php echo htmlspecialchars($rp['ficheiro']); ?>" alt="" class="rounded object-fit-cover" style="width: 32px; height: 24px;">
                                <?php endif; ?>
                                </td>
                                <td class="fw-semibold text-white"><?php echo htmlspecialchars($rp['titulo']); ?></td>
                                <td class="text-slate-400"><?php echo htmlspecialchars($rp['username']); ?></td>
                                <td>
                                    <?php if ($rp['visibilidade'] === 'publico'): ?>
                                        <span class="text-success small"><i class="bi bi-globe me-1"></i>Pública</span>
                                    <?php else: ?>
                                        <span class="text-danger small"><i class="bi bi-lock me-1"></i>Privada</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end text-slate-500 small"><?php echo date('d-m-Y', strtotime($rp['data_upload'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
