# Guia de Migração para MVC + Composer

## Situação Atual

Seu sistema está usando uma abordagem **Híbrida Evolutiva**:

- ✅ **Core MVC** criado na raiz com Composer e PSR-4
- ✅ **Módulo Petição** já tem MVC próprio e está integrado via autoload
- ✅ **Sistema Advogado** pode migrar gradualmente para o novo core
- ✅ **Compatibilidade Legada** mantida através de `app/Core/legacy.php`

## Estrutura Criada

```
mix/
├── composer.json              # Novo composer na raiz
├── .env                       # Configurações centralizadas
├── .env.example               # Template de configurações
├── app/
│   ├── Core/                  # Core MVC do sistema
│   │   ├── bootstrap.php      # Carregamento principal
│   │   ├── legacy.php         # Ponte de compatibilidade
│   │   ├── helpers.php        # Funções globais
│   │   ├── Router.php         # Sistema de rotas
│   │   ├── Config/
│   │   │   └── Database.php   # Conexão unificada
│   │   ├── Controllers/
│   │   │   └── Controller.php # Controller base
│   │   ├── Models/
│   │   │   └── Model.php      # Model base
│   │   ├── Views/             # Views do core
│   │   ├── Middlewares/       # Middlewares
│   │   └── Services/           # Serviços
│   └── Modules/
│       └── Advogado/          # Módulo do advogado
│           ├── Controllers/
│           │   └── DashboardController.php
│           ├── Models/
│           └── Views/
│               └── dashboard/
│                   └── index.php
├── peticao/                   # Módulo petição (já existe)
│   ├── app/                   # MVC do petição
│   ├── composer.json          # Composer próprio mantido
│   └── vendor/                # Dependências próprias
└── gerador-contratos/         # Módulo contratos
    ├── composer.json          # Composer para dependências
```

## Como Usar

### 1. Para páginas existentes (Compatibilidade Legada)

As páginas existentes continuam funcionando normalmente. Basta adicionar no topo:

```php
<?php
require_once 'app/Core/legacy.php';
// ... resto do código existente
```

**Exemplo** - Já aplicado em `dashboard.php`:
```php
<?php
require_once 'app/Core/legacy.php';
// O resto do código continua igual
```

### 2. Para novas páginas (MVC)

Use a nova estrutura MVC:

**1. Crie o Controller:**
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
        
        // Sua lógica aqui
        $dados = $this->buscarDados();
        
        $this->view('advogado.sua_pagina.index', [
            'dados' => $dados,
            'title' => 'Sua Página'
        ]);
    }
}
```

**2. Crie a View:**
```php
<?php declare(strict_types=1); ?>
<!DOCTYPE html>
<html>
<head>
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

**3. Adicione a rota em `index_new.php`:**
```php
Router::get('/sua-pagina', 'Modules\Advogado\Controllers\SuaPaginaController@index');
```

### 3. Para migrar páginas existentes gradualmente

Você pode migrar página por página:

1. **Crie o controller** correspondente
2. **Mova a lógica** do arquivo PHP para o controller
3. **Crie a view** com o HTML
4. **Adicione a rota** no router
5. **Teste** acessando via rota nova
6. **Remova** o arquivo antigo quando estiver funcionando

## Benefícios da Nova Estrutura

### ✅ Organização
- Código separado em camadas (Controller, Model, View)
- Namespaces evitam conflitos
- Autoloading automático via Composer

### ✅ Manutenibilidade
- Helpers globais disponíveis em todo lugar
- Configuração centralizada no .env
- Database unificado

### ✅ Escalabilidade
- Fácil adicionar novos módulos
- Sistema de rotas flexível
- Controllers e Models reutilizáveis

### ✅ Compatibilidade
- Código legado continua funcionando
- Migração gradual possível
- Zero downtime durante transição

## Próximos Passos Sugeridos

### Fase 1 - Básico (Feito)
- ✅ Core MVC criado
- ✅ Composer configurado
- ✅ Database unificado
- ✅ Helpers globais
- ✅ Exemplo de Dashboard Controller

### Fase 2 - Migração Gradual
- [ ] Migrar `clientes.php` para ClienteController
- [ ] Migrar `processos.php` para ProcessoController
- [ ] Migrar `agenda.php` para AgendaController
- [ ] Migrar `financeiro.php` para FinanceiroController

### Fase 3 - Integração de Módulos
- [ ] Integrar totalmente módulo `peticao` ao core
- [ ] Migrar `gerador-contratos` para estrutura MVC
- [ ] Criar sistema de rotas unificado

### Fase 4 - Otimização
- [ ] Implementar middlewares de autenticação
- [ ] Criar sistema de permissões
- [ ] Adicionar cache onde necessário
- [ ] Implementar testes

## Comandos Úteis

### Instalar/Atualizar dependências
```bash
composer install
composer update
```

### Regenerar autoload
```bash
composer dump-autoload
```

### Verificar estrutura
```bash
# Listar diretórios do core
ls app/Core/

# Verificar composer.json
cat composer.json
```

## Dicas Importantes

1. **Não remova arquivos antigos** antes de testar os novos
2. **Use o legacy.php** durante a transição para compatibilidade
3. **Migre uma página por vez** para evitar problemas
4. **Teste cada migração** antes de continuar
5. **Mantenha backup** antes de grandes mudanças

## Ajuda

Se precisar de ajuda para migrar uma página específica, basta pedir:
- Qual página quer migrar (ex: clientes.php)
- Eu crio o Controller, Model e View correspondentes
- Explico como integrar no sistema

A migração é segura e pode ser feita gradualmente sem quebrar o sistema existente!
