# Sistema do Advogado - Nova Arquitetura MVC

## 📋 Visão Geral

O sistema foi migrado para uma arquitetura **Híbrida Evolutiva** que combina:
- ✅ **Core MVC** centralizado com Composer
- ✅ **Módulos independentes** (Petição, Contratos, Advogado)
- ✅ **Compatibilidade total** com código legado
- ✅ **Migração gradual** sem downtime

## 🏗️ Estrutura de Diretórios

```
mix/                              # Raiz do projeto
├── composer.json                 # ⭐ Composer principal (PSR-4 unificado)
├── .env                          # ⭐ Configurações centralizadas
├── .env.example                  # Template de configurações
├── index.php                     # Index legado (mantido)
├── index_new.php                 # ⭐ Index com Router MVC (futuro)
│
├── app/                          # ⭐ Nova estrutura MVC
│   ├── Core/                     # Core do sistema
│   │   ├── bootstrap.php         # Carregamento principal
│   │   ├── legacy.php            # Ponte compatibilidade legada
│   │   ├── helpers.php           # Funções globais
│   │   ├── Router.php            # Sistema de rotas
│   │   ├── Config/
│   │   │   └── Database.php      # Database unificado
│   │   ├── Controllers/
│   │   │   └── Controller.php    # Controller base
│   │   ├── Models/
│   │   │   └── Model.php         # Model base
│   │   ├── Views/                # Views do core
│   │   ├── Middlewares/          # Middlewares
│   │   └── Services/              # Serviços
│   │
│   └── Modules/                  # ⭐ Módulos do sistema
│       ├── Advogado/             # Módulo do advogado
│       │   ├── Controllers/
│       │   │   └── DashboardController.php
│       │   ├── Models/
│       │   └── Views/
│       │       └── dashboard/
│       │           └── index.php
│       │
│       ├── Peticao/              # Módulo petição (link)
│       └── Contratos/            # Módulo contratos (link)
│
├── peticao/                      # Módulo Petição (existente)
│   ├── app/                      # MVC do petição
│   │   ├── Controllers/
│   │   ├── Views/
│   │   ├── bootstrap.php         # Bootstrap próprio
│   │   └── init.php              # ⭐ Agora usa core principal
│   ├── composer.json             # Composer próprio (mantido)
│   └── vendor/                   # Dependências próprias
│
├── gerador-contratos/            # Módulo Contratos
│   ├── composer.json             # Composer para dependências
│   └── uploads/
│
├── config/                       # Configurações legadas
│   ├── database.php              # ⭐ Ainda usado por compatibilidade
│   ├── auth.php                  # Autenticação legada
│   └── init.php                  # Init legado
│
├── dashboard.php                 # ⭐ Exemplo migrado (usa legacy.php)
├── clientes.php                  # Páginas legadas (a migrar)
├── processos.php                 # Páginas legadas (a migrar)
└── ...                           # Outras páginas legadas
```

## 🚀 Como Usar

### Para Páginas Legadas (Atual)

Basta adicionar no topo do arquivo:

```php
<?php
require_once 'app/Core/legacy.php';
// ... resto do código existente continua igual
```

**Exemplo** - Já aplicado em `dashboard.php`:
```php
<?php
require_once 'app/Core/legacy.php';

// Todo o código existente funciona normalmente
$db = Database::getConnection();
$escritorio_id = $_SESSION['escritorio_id'];
// etc...
```

### Para Novas Páginas (MVC)

**1. Controller** (`app/Modules/Advogado/Controllers/SuaPaginaController.php`):
```php
<?php
namespace Modules\Advogado\Controllers;

use Core\Controllers\Controller;

class SuaPaginaController extends Controller
{
    public function index(): void
    {
        $this->requireAuth();
        $this->requireEscritorio();
        
        $dados = $this->buscarDados();
        
        $this->view('advogado.sua_pagina.index', [
            'dados' => $dados,
            'title' => 'Sua Página'
        ]);
    }
    
    private function buscarDados(): array
    {
        // Sua lógica de busca de dados
        return [];
    }
}
```

**2. View** (`app/Modules/Advogado/Views/sua_pagina/index.php`):
```php
<?php declare(strict_types=1); ?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title><?= e($title) ?></title>
</head>
<body>
    <h1><?= e($title) ?></h1>
    <?php foreach ($dados as $dado): ?>
        <p><?= e($dado['nome']) ?></p>
    <?php endforeach; ?>
</body>
</html>
```

**3. Rota** (adicione em `index_new.php`):
```php
Router::get('/sua-pagina', 'Modules\Advogado\Controllers\SuaPaginaController@index');
```

## 🔧 Configuração

### .env (Configurações Centralizadas)

```bash
# Ambiente
APP_ENV=development
APP_DEBUG=true
APP_URL=http://localhost/mix

# Banco de Dados
DB_HOST=localhost
DB_NAME=sistemadoadv_jonathan2
DB_USER=root
DB_PASS=

# Prefixo de tabelas (opcional)
DB_TABLE_PREFIX=
```

### Composer (Autoloading)

O `composer.json` principal configura namespaces para todos os módulos:

```json
{
  "autoload": {
    "psr-4": {
      "Core\\": "app/Core/",
      "Modules\\Advogado\\": "app/Modules/Advogado/",
      "Modules\\Peticao\\": "peticao/app/",
      "Modules\\Contratos\\": "gerador-contratos/app/"
    }
  }
}
```

## 📦 Helpers Globais Disponíveis

```php
// HTML escaping
e($string);
h($string);

// URLs
base_url($path);
asset($path);

// Sessão
session_get($key, $default);
session_set($key, $value);
session_has($key);
session_flash($key);

// Formulários
old($key);

// Formatação
formatarData($data, $formato);
formatarMoeda($valor);
formatarCPF($cpf);
formatarCNPJ($cnpj);

// Autenticação
isSuperAdmin();
```

## 🎯 Benefícios da Nova Arquitetura

### ✅ Organização
- Código separado em camadas (MVC)
- Namespaces evitam conflitos
- Autoloading automático

### ✅ Manutenibilidade
- Helpers globais disponíveis
- Configuração centralizada
- Database unificado

### ✅ Escalabilidade
- Fácil adicionar módulos
- Sistema de rotas flexível
- Controllers/Models reutilizáveis

### ✅ Compatibilidade
- Código legado funciona
- Migração gradual
- Zero downtime

## 🔄 Processo de Migração

### 1. Migrar Página por Página

Para cada página legada:

1. **Criar Controller** correspondente
2. **Mover lógica** do PHP para o controller
3. **Criar View** com o HTML
4. **Adicionar rota** no router
5. **Testar** nova rota
6. **Atualizar links** para usar nova rota
7. **Remover arquivo** antigo quando estiver estável

### 2. Exemplo de Migração

**Antes** (`clientes.php`):
```php
<?php
require_once 'config/database.php';
require_once 'config/auth.php';

$db = Database::getConnection();
$clientes = $db->query("SELECT * FROM clientes")->fetchAll();
?>
<html>
    <!-- HTML com foreach -->
</html>
```

**Depois** (Controller):
```php
<?php
namespace Modules\Advogado\Controllers;

use Core\Controllers\Controller;

class ClienteController extends Controller
{
    public function index(): void
    {
        $this->requireAuth();
        $this->requireEscritorio();
        
        $stmt = $this->db->prepare("SELECT * FROM clientes WHERE escritorio_id = ?");
        $stmt->execute([$this->getEscritorioId()]);
        $clientes = $stmt->fetchAll();
        
        $this->view('advogado.clientes.index', [
            'clientes' => $clientes,
            'title' => 'Clientes'
        ]);
    }
}
```

**Depois** (View):
```php
<?php declare(strict_types=1); ?>
<?php foreach ($clientes as $cliente): ?>
    <tr>
        <td><?= e($cliente['nome']) ?></td>
        <!-- outros campos -->
    </tr>
<?php endforeach; ?>
```

## 🛠️ Comandos Úteis

```bash
# Instalar dependências
composer install

# Atualizar dependências
composer update

# Regenerar autoload (após adicionar novos controllers/models)
composer dump-autoload

# Verificar estrutura
ls app/Core/
ls app/Modules/Advogado/
```

## 📝 Próximos Passos

### Curto Prazo
- [ ] Migrar `clientes.php` → ClienteController
- [ ] Migrar `processos.php` → ProcessoController
- [ ] Migrar `agenda.php` → AgendaController
- [ ] Migrar `financeiro.php` → FinanceiroController

### Médio Prazo
- [ ] Implementar sistema de rotas completo
- [ ] Criar middlewares de autenticação
- [ ] Adicionar sistema de permissões
- [ ] Implementar cache

### Longo Prazo
- [ ] Migrar totalmente o módulo contratos
- [ ] Unificar sistema de templates
- [ ] Adicionar testes automatizados
- [ ] Documentar API

## ⚠️ Notas Importantes

1. **Não remova arquivos antigos** antes de testar os novos
2. **Use legacy.php** durante transição para compatibilidade
3. **Migre uma página por vez** para evitar problemas
4. **Teste cada migração** antes de continuar
5. **Mantenha backup** antes de grandes mudanças

## 🆘 Ajuda

- Para migrar uma página específica, peça ajuda
- Reporte problemas no arquivo correspondente
- Verifique `MIGRATION_GUIDE.md` para detalhes

---

**Status**: ✅ Core MVC implementado, migração em andamento
**Compatibilidade**: ✅ 100% com código legado
**Downtime**: ✅ Zero durante migração gradual
