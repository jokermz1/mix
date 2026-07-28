<?php
/**
 * Script completo para análise de estrutura de arquivos e banco de dados
 * 
 * Funcionalidades:
 * 1. Escaneia toda estrutura de pastas e arquivos
 * 2. Analisa estrutura completa do banco de dados
 * 3. Mostra relacionamentos (chaves estrangeiras)
 * 4. Gera relatório detalhado
 */

// Configuração do banco de dados
define('DB_HOST', 'localhost');
define('DB_NAME', 'ferramentasdaweb_adv');
define('DB_USER', 'ferramentasdaweb_adv');
define('DB_PASS', '7UkG2CfMvbtYT4CvNYds');

// Configurações do script
define('ROOT_PATH', __DIR__); // Diretório atual do script
define('MAX_DEPTH', 10); // Profundidade máxima de pastas a serem escaneadas
define('EXCLUDE_DIRS', ['.git', 'node_modules', 'vendor', 'cache', 'logs', 'tmp']);
define('EXCLUDE_FILES', ['.DS_Store', 'Thumbs.db']);

/**
 * Classe principal para análise do sistema
 */
class SystemAnalyzer {
    private $dbConnection = null;
    private $report = [];
    
    /**
     * Construtor - inicia a conexão com o banco de dados
     */
    public function __construct() {
        $this->connectToDatabase();
        $this->report['analysis_date'] = date('Y-m-d H:i:s');
        $this->report['server_info'] = $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown';
        $this->report['php_version'] = phpversion();
    }
    
    /**
     * Conecta ao banco de dados MySQL
     */
    private function connectToDatabase() {
        try {
            $this->dbConnection = new PDO(
                "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false
                ]
            );
            $this->report['database_connection'] = 'success';
        } catch (PDOException $e) {
            $this->report['database_connection'] = 'error';
            $this->report['database_error'] = $e->getMessage();
        }
    }
    
    /**
     * Escaneia toda estrutura de diretórios
     */
    public function scanDirectoryStructure($path = null, $depth = 0) {
        if ($path === null) {
            $path = ROOT_PATH;
            $this->report['directory_structure'] = [];
        }
        
        if ($depth > MAX_DEPTH) {
            return;
        }
        
        $items = scandir($path);
        $relativePath = str_replace(ROOT_PATH, '', $path);
        
        $structure = [
            'path' => $relativePath ?: '/',
            'full_path' => $path,
            'directories' => [],
            'files' => []
        ];
        
        foreach ($items as $item) {
            if ($item == '.' || $item == '..') continue;
            
            $fullItemPath = $path . DIRECTORY_SEPARATOR . $item;
            
            // Pular diretórios e arquivos excluídos
            if (in_array($item, EXCLUDE_DIRS) || in_array($item, EXCLUDE_FILES)) {
                continue;
            }
            
            if (is_dir($fullItemPath)) {
                $structure['directories'][$item] = $this->scanDirectoryStructure($fullItemPath, $depth + 1);
            } else {
                $fileInfo = $this->getFileInfo($fullItemPath);
                $structure['files'][$item] = $fileInfo;
            }
        }
        
        if ($relativePath == '') {
            $this->report['directory_structure'] = $structure;
        }
        
        return $structure;
    }
    
    /**
     * Obtém informações detalhadas de um arquivo
     */
    private function getFileInfo($filePath) {
        $info = [
            'size' => filesize($filePath),
            'size_formatted' => $this->formatBytes(filesize($filePath)),
            'extension' => pathinfo($filePath, PATHINFO_EXTENSION),
            'last_modified' => date('Y-m-d H:i:s', filemtime($filePath)),
            'permissions' => substr(sprintf('%o', fileperms($filePath)), -4),
            'type' => $this->getFileType(pathinfo($filePath, PATHINFO_EXTENSION))
        ];
        
        // Para arquivos PHP, tenta identificar classes/funções
        if ($info['extension'] == 'php') {
            $info['php_content'] = $this->analyzePhpFile($filePath);
        }
        
        return $info;
    }
    
    /**
     * Analisa arquivo PHP em busca de classes e funções
     */
    private function analyzePhpFile($filePath) {
        $content = file_get_contents($filePath);
        $analysis = [];
        
        // Buscar classes
        preg_match_all('/class\s+([a-zA-Z0-9_]+)/', $content, $classes);
        if (!empty($classes[1])) {
            $analysis['classes'] = $classes[1];
        }
        
        // Buscar funções
        preg_match_all('/function\s+([a-zA-Z0-9_]+)\s*\(/', $content, $functions);
        if (!empty($functions[1])) {
            $analysis['functions'] = $functions[1];
        }
        
        // Buscar namespaces
        preg_match('/namespace\s+([a-zA-Z0-9_\\\\]+);/', $content, $namespace);
        if (!empty($namespace[1])) {
            $analysis['namespace'] = $namespace[1];
        }
        
        return $analysis;
    }
    
    /**
     * Analisa estrutura completa do banco de dados
     */
    public function analyzeDatabase() {
        if (!$this->dbConnection) {
            $this->report['database_analysis'] = ['error' => 'Não foi possível conectar ao banco de dados'];
            return;
        }
        
        $databaseInfo = [
            'database_name' => DB_NAME,
            'host' => DB_HOST,
            'tables' => []
        ];
        
        try {
            // Buscar todas as tabelas
            $stmt = $this->dbConnection->query("SHOW TABLES");
            $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            foreach ($tables as $table) {
                $tableInfo = $this->analyzeTable($table);
                $databaseInfo['tables'][$table] = $tableInfo;
            }
            
            $this->report['database_analysis'] = $databaseInfo;
            
        } catch (PDOException $e) {
            $this->report['database_analysis'] = ['error' => $e->getMessage()];
        }
    }
    
    /**
     * Analisa estrutura de uma tabela específica
     */
    private function analyzeTable($tableName) {
        $tableInfo = [
            'columns' => [],
            'primary_keys' => [],
            'foreign_keys' => [],
            'indexes' => [],
            'total_rows' => 0,
            'engine' => '',
            'collation' => ''
        ];
        
        // Informações da tabela
        $stmt = $this->dbConnection->query("SHOW TABLE STATUS LIKE '$tableName'");
        $tableStatus = $stmt->fetch();
        $tableInfo['engine'] = $tableStatus['Engine'];
        $tableInfo['collation'] = $tableStatus['Collation'];
        $tableInfo['total_rows'] = $tableStatus['Rows'];
        
        // Colunas da tabela
        $stmt = $this->dbConnection->query("DESCRIBE $tableName");
        $columns = $stmt->fetchAll();
        
        foreach ($columns as $column) {
            $columnInfo = [
                'type' => $column['Type'],
                'null' => $column['Null'],
                'key' => $column['Key'],
                'default' => $column['Default'],
                'extra' => $column['Extra']
            ];
            
            $tableInfo['columns'][$column['Field']] = $columnInfo;
            
            if ($column['Key'] == 'PRI') {
                $tableInfo['primary_keys'][] = $column['Field'];
            }
        }
        
        // Chaves estrangeiras
        $foreignKeys = $this->getForeignKeys($tableName);
        $tableInfo['foreign_keys'] = $foreignKeys;
        
        // Índices
        $stmt = $this->dbConnection->query("SHOW INDEX FROM $tableName");
        $indexes = $stmt->fetchAll();
        foreach ($indexes as $index) {
            if (!isset($tableInfo['indexes'][$index['Key_name']])) {
                $tableInfo['indexes'][$index['Key_name']] = [
                    'columns' => [],
                    'unique' => ($index['Non_unique'] == 0)
                ];
            }
            $tableInfo['indexes'][$index['Key_name']]['columns'][] = $index['Column_name'];
        }
        
        return $tableInfo;
    }
    
    /**
     * Obtém chaves estrangeiras de uma tabela
     */
    private function getForeignKeys($tableName) {
        $foreignKeys = [];
        
        try {
            $stmt = $this->dbConnection->prepare("
                SELECT 
                    kcu.CONSTRAINT_NAME,
                    kcu.COLUMN_NAME,
                    kcu.REFERENCED_TABLE_SCHEMA,
                    kcu.REFERENCED_TABLE_NAME,
                    kcu.REFERENCED_COLUMN_NAME,
                    rc.UPDATE_RULE,
                    rc.DELETE_RULE
                FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE kcu
                JOIN INFORMATION_SCHEMA.REFERENTIAL_CONSTRAINTS rc
                    ON kcu.CONSTRAINT_NAME = rc.CONSTRAINT_NAME
                WHERE kcu.TABLE_SCHEMA = :database
                    AND kcu.TABLE_NAME = :table
                    AND kcu.REFERENCED_TABLE_NAME IS NOT NULL
            ");
            
            $stmt->execute([
                ':database' => DB_NAME,
                ':table' => $tableName
            ]);
            
            $foreignKeys = $stmt->fetchAll();
            
        } catch (PDOException $e) {
            // Erro ao buscar chaves estrangeiras
        }
        
        return $foreignKeys;
    }
    
    /**
     * Gera relatório visual completo
     */
    public function generateReport() {
        ?>
        <!DOCTYPE html>
        <html lang="pt-br">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Análise Completa do Sistema</title>
            <style>
                * {
                    margin: 0;
                    padding: 0;
                    box-sizing: border-box;
                }
                
                body {
                    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
                    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                    padding: 20px;
                    color: #333;
                }
                
                .container {
                    max-width: 1400px;
                    margin: 0 auto;
                }
                
                .header {
                    background: white;
                    border-radius: 10px;
                    padding: 30px;
                    margin-bottom: 30px;
                    box-shadow: 0 10px 30px rgba(0,0,0,0.1);
                }
                
                .header h1 {
                    color: #667eea;
                    margin-bottom: 10px;
                }
                
                .stats {
                    display: grid;
                    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
                    gap: 20px;
                    margin-bottom: 30px;
                }
                
                .stat-card {
                    background: white;
                    border-radius: 10px;
                    padding: 20px;
                    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
                }
                
                .stat-card h3 {
                    color: #667eea;
                    margin-bottom: 15px;
                    font-size: 1.2em;
                }
                
                .stat-value {
                    font-size: 2em;
                    font-weight: bold;
                    color: #764ba2;
                }
                
                .section {
                    background: white;
                    border-radius: 10px;
                    padding: 25px;
                    margin-bottom: 30px;
                    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
                }
                
                .section h2 {
                    color: #667eea;
                    margin-bottom: 20px;
                    padding-bottom: 10px;
                    border-bottom: 2px solid #667eea;
                }
                
                .section h3 {
                    color: #764ba2;
                    margin: 20px 0 10px 0;
                }
                
                .folder-tree {
                    font-family: 'Courier New', monospace;
                    font-size: 14px;
                    line-height: 1.6;
                }
                
                .folder {
                    color: #667eea;
                    font-weight: bold;
                }
                
                .file {
                    color: #333;
                }
                
                .file-info {
                    margin-left: 20px;
                    font-size: 12px;
                    color: #666;
                }
                
                .table-container {
                    overflow-x: auto;
                    margin-top: 15px;
                }
                
                table {
                    width: 100%;
                    border-collapse: collapse;
                    margin-top: 10px;
                }
                
                th, td {
                    border: 1px solid #ddd;
                    padding: 12px;
                    text-align: left;
                    vertical-align: top;
                }
                
                th {
                    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                    color: white;
                    font-weight: bold;
                }
                
                tr:nth-child(even) {
                    background-color: #f9f9f9;
                }
                
                tr:hover {
                    background-color: #f0f0f0;
                }
                
                .badge {
                    display: inline-block;
                    padding: 3px 8px;
                    border-radius: 4px;
                    font-size: 11px;
                    font-weight: bold;
                    margin: 2px;
                }
                
                .badge-primary {
                    background: #667eea;
                    color: white;
                }
                
                .badge-success {
                    background: #48bb78;
                    color: white;
                }
                
                .badge-warning {
                    background: #ed8936;
                    color: white;
                }
                
                .badge-danger {
                    background: #f56565;
                    color: white;
                }
                
                .error {
                    background: #fee;
                    border-left: 4px solid #f56565;
                    padding: 15px;
                    margin: 10px 0;
                }
                
                .success {
                    background: #efe;
                    border-left: 4px solid #48bb78;
                    padding: 15px;
                    margin: 10px 0;
                }
                
                @media (max-width: 768px) {
                    .stats {
                        grid-template-columns: 1fr;
                    }
                    
                    .section {
                        padding: 15px;
                    }
                }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="header">
                    <h1>🔍 Análise Completa do Sistema</h1>
                    <p>Data da análise: <?php echo $this->report['analysis_date']; ?></p>
                    <p>PHP Version: <?php echo $this->report['php_version']; ?></p>
                    <p>Server: <?php echo htmlspecialchars($this->report['server_info']); ?></p>
                </div>
                
                <?php $this->renderStats(); ?>
                <?php $this->renderDirectoryStructure(); ?>
                <?php $this->renderDatabaseAnalysis(); ?>
            </div>
        </body>
        </html>
        <?php
    }
    
    /**
     * Renderiza estatísticas gerais
     */
    private function renderStats() {
        $totalFiles = $this->countFiles($this->report['directory_structure']);
        $totalDirs = $this->countDirectories($this->report['directory_structure']);
        $totalTables = isset($this->report['database_analysis']['tables']) ? count($this->report['database_analysis']['tables']) : 0;
        $totalSize = $this->calculateTotalSize($this->report['directory_structure']);
        
        ?>
        <div class="stats">
            <div class="stat-card">
                <h3>📁 Total de Arquivos</h3>
                <div class="stat-value"><?php echo $totalFiles; ?></div>
            </div>
            <div class="stat-card">
                <h3>📂 Total de Pastas</h3>
                <div class="stat-value"><?php echo $totalDirs; ?></div>
            </div>
            <div class="stat-card">
                <h3>💾 Tamanho Total</h3>
                <div class="stat-value"><?php echo $this->formatBytes($totalSize); ?></div>
            </div>
            <div class="stat-card">
                <h3>🗄️ Tabelas no Banco</h3>
                <div class="stat-value"><?php echo $totalTables; ?></div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Renderiza estrutura de diretórios
     */
    private function renderDirectoryStructure() {
        ?>
        <div class="section">
            <h2>📁 Estrutura de Pastas e Arquivos</h2>
            <div class="folder-tree">
                <?php $this->renderDirectoryTree($this->report['directory_structure']); ?>
            </div>
        </div>
        <?php
    }
    
    /**
     * Renderiza árvore de diretórios recursivamente
     */
    private function renderDirectoryTree($structure, $level = 0) {
        $indent = str_repeat('&nbsp;&nbsp;&nbsp;', $level);
        
        // Renderizar arquivos primeiro
        foreach ($structure['files'] as $fileName => $fileInfo) {
            echo "<div class='file'>";
            echo $indent . "📄 " . htmlspecialchars($fileName);
            echo "<span class='file-info'> - {$fileInfo['size_formatted']} - {$fileInfo['last_modified']}</span>";
            
            if (!empty($fileInfo['php_content']['classes'])) {
                echo "<div class='file-info'>Classes: " . implode(', ', $fileInfo['php_content']['classes']) . "</div>";
            }
            
            echo "</div>";
        }
        
        // Renderizar subdiretórios
        foreach ($structure['directories'] as $dirName => $subStructure) {
            echo "<div class='folder'>";
            echo $indent . "📁 " . htmlspecialchars($dirName) . "/";
            echo "</div>";
            $this->renderDirectoryTree($subStructure, $level + 1);
        }
    }
    
    /**
     * Renderiza análise do banco de dados
     */
    private function renderDatabaseAnalysis() {
        if (!isset($this->report['database_analysis']) || isset($this->report['database_analysis']['error'])) {
            ?>
            <div class="section">
                <h2>🗄️ Análise do Banco de Dados</h2>
                <div class="error">
                    ❌ Erro ao conectar ao banco de dados: <?php echo $this->report['database_analysis']['error'] ?? 'Erro desconhecido'; ?>
                </div>
            </div>
            <?php
            return;
        }
        
        $db = $this->report['database_analysis'];
        ?>
        <div class="section">
            <h2>🗄️ Análise do Banco de Dados</h2>
            <p><strong>Database:</strong> <?php echo htmlspecialchars($db['database_name']); ?></p>
            <p><strong>Host:</strong> <?php echo htmlspecialchars($db['host']); ?></p>
            
            <?php foreach ($db['tables'] as $tableName => $tableInfo): ?>
                <h3>📊 Tabela: <?php echo htmlspecialchars($tableName); ?></h3>
                <p>
                    <span class="badge badge-primary">Engine: <?php echo $tableInfo['engine']; ?></span>
                    <span class="badge badge-success">Rows: <?php echo number_format($tableInfo['total_rows']); ?></span>
                    <span class="badge badge-info">Collation: <?php echo $tableInfo['collation']; ?></span>
                </p>
                
                <h4>Colunas:</h4>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Campo</th>
                                <th>Tipo</th>
                                <th>Nulo</th>
                                <th>Chave</th>
                                <th>Default</th>
                                <th>Extra</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tableInfo['columns'] as $columnName => $columnInfo): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($columnName); ?></strong></td>
                                    <td><?php echo htmlspecialchars($columnInfo['type']); ?></td>
                                    <td><?php echo $columnInfo['null'] == 'YES' ? '✅ Sim' : '❌ Não'; ?></td>
                                    <td>
                                        <?php 
                                        if ($columnInfo['key'] == 'PRI') echo '<span class="badge badge-danger">PRIMARY</span>';
                                        if ($columnInfo['key'] == 'MUL') echo '<span class="badge badge-warning">FOREIGN</span>';
                                        if ($columnInfo['key'] == 'UNI') echo '<span class="badge badge-success">UNIQUE</span>';
                                        ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($columnInfo['default'] ?? 'NULL'); ?></td>
                                    <td><?php echo htmlspecialchars($columnInfo['extra']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <?php if (!empty($tableInfo['foreign_keys'])): ?>
                    <h4>🔗 Chaves Estrangeiras:</h4>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>Constraint</th>
                                    <th>Coluna</th>
                                    <th>Referencia Tabela</th>
                                    <th>Referencia Coluna</th>
                                    <th>ON UPDATE</th>
                                    <th>ON DELETE</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($tableInfo['foreign_keys'] as $fk): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($fk['CONSTRAINT_NAME']); ?></td>
                                        <td><?php echo htmlspecialchars($fk['COLUMN_NAME']); ?></td>
                                        <td><?php echo htmlspecialchars($fk['REFERENCED_TABLE_NAME']); ?></td>
                                        <td><?php echo htmlspecialchars($fk['REFERENCED_COLUMN_NAME']); ?></td>
                                        <td><?php echo htmlspecialchars($fk['UPDATE_RULE']); ?></td>
                                        <td><?php echo htmlspecialchars($fk['DELETE_RULE']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
                
                <?php if (!empty($tableInfo['indexes'])): ?>
                    <h4>📌 Índices:</h4>
                    <ul>
                        <?php foreach ($tableInfo['indexes'] as $indexName => $indexInfo): ?>
                            <li>
                                <strong><?php echo htmlspecialchars($indexName); ?></strong> 
                                (<?php echo $indexInfo['unique'] ? 'UNIQUE' : 'NON-UNIQUE'; ?>): 
                                <?php echo implode(', ', $indexInfo['columns']); ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                
                <hr style="margin: 20px 0;">
            <?php endforeach; ?>
        </div>
        <?php
    }
    
    /**
     * Conta total de arquivos
     */
    private function countFiles($structure) {
        $count = count($structure['files']);
        foreach ($structure['directories'] as $subStructure) {
            $count += $this->countFiles($subStructure);
        }
        return $count;
    }
    
    /**
     * Conta total de diretórios
     */
    private function countDirectories($structure) {
        $count = count($structure['directories']);
        foreach ($structure['directories'] as $subStructure) {
            $count += $this->countDirectories($subStructure);
        }
        return $count;
    }
    
    /**
     * Calcula tamanho total dos arquivos
     */
    private function calculateTotalSize($structure) {
        $size = 0;
        foreach ($structure['files'] as $fileInfo) {
            $size += $fileInfo['size'];
        }
        foreach ($structure['directories'] as $subStructure) {
            $size += $this->calculateTotalSize($subStructure);
        }
        return $size;
    }
    
    /**
     * Formata bytes para formato legível
     */
    private function formatBytes($bytes, $precision = 2) {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= pow(1024, $pow);
        return round($bytes, $precision) . ' ' . $units[$pow];
    }
    
    /**
     * Identifica tipo do arquivo
     */
    private function getFileType($extension) {
        $types = [
            'php' => 'Script PHP',
            'html' => 'HTML',
            'css' => 'CSS',
            'js' => 'JavaScript',
            'json' => 'JSON',
            'xml' => 'XML',
            'txt' => 'Texto',
            'sql' => 'SQL',
            'jpg' => 'Imagem',
            'png' => 'Imagem',
            'gif' => 'Imagem',
            'pdf' => 'PDF',
            'zip' => 'Arquivo Compactado'
        ];
        return $types[$extension] ?? 'Desconhecido';
    }
}

// Executar análise
$analyzer = new SystemAnalyzer();
$analyzer->scanDirectoryStructure();
$analyzer->analyzeDatabase();
$analyzer->generateReport();
?>