<?php
// pages/pesquisar.php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

$pdo = getDBConnection();
$translations = getTranslations();

// Carrega todas as categorias para preenchimento de filtros
$catsStmt = $pdo->query("SELECT * FROM categorias ORDER BY tipo ASC, nome ASC");
$allCategories = $catsStmt->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>

<div class="row mb-4">
    <div class="col-12">
        <h3 class="fw-bold text-white mb-1"><i class="bi bi-search text-indigo-500 me-2"></i>Pesquisa Avançada</h3>
        <p class="text-slate-400 small">Encontre fotografias públicas por título, descrição, tags ou categoria com atualização em tempo real.</p>
    </div>
</div>

<!-- Barra de Pesquisa e Filtros AJAX -->
<div class="row mb-5 g-3 align-items-center">
    <div class="col-md-6">
        <label for="liveSearch" class="form-label text-slate-400 small">Termo de Pesquisa</label>
        <div class="input-group">
            <span class="input-group-text bg-slate-950 border-slate-800 text-slate-400"><i class="bi bi-search"></i></span>
            <input type="text" id="liveSearch" class="form-control bg-slate-950 border-slate-800 text-white" 
                   placeholder="<?php echo htmlspecialchars(__('search_placeholder', 'Escreva algo para pesquisar...')); ?>">
        </div>
    </div>
    <div class="col-md-4">
        <label for="categoryFilter" class="form-label text-slate-400 small">Categoria</label>
        <select id="categoryFilter" class="form-select bg-slate-950 border-slate-800 text-white">
            <option value=""><?php echo htmlspecialchars(__('filter_all', 'Todas as Categorias')); ?></option>
            <?php foreach ($allCategories as $cat): ?>
                <option value="<?php echo (int)$cat['id']; ?>">
                    <?php echo htmlspecialchars($cat['nome']); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-2 d-flex align-items-end" style="height: 70px;">
        <button type="button" id="clearFilter" class="btn btn-outline-slate w-100 text-white border-slate-800 py-2"><i class="bi bi-x-lg me-1"></i>Limpar</button>
    </div>
</div>

<!-- Grid de Resultados AJAX -->
<div class="row g-4" id="galleryContainer">
    <!-- Os resultados da pesquisa serão injetados dinamicamente via assets/js/pesquisa.js -->
</div>

<!-- Script de Pesquisa AJAX -->
<script src="../assets/js/pesquisa.js"></script>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
