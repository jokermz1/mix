# PeticaoSaaS (PHP + MySQL) — Editor e Gestão Multi-Tenant

Sistema web para **criação/edição/publicação de documentos** (petições/modelos) com **multi-tenancy** (tenant por instituição) e **controle de acesso por papéis** (admin / customer).  
Projeto feito em PHP “vanilla”, usando **Composer (autoload)** e **dotenv (.env)**.

---

## Sumário

- [Visão geral](#visão-geral)
- [Stack e dependências](#stack-e-dependências)
- [Estrutura do projeto](#estrutura-do-projeto)
- [Como rodar localmente (XAMPP)](#como-rodar-localmente-xampp)
- [Configuração do `.env`](#configuração-do-env)
- [Banco de dados](#banco-de-dados)
- [Rotas/páginas principais](#rotaspáginas-principais)
- [Uploads de arquivos](#uploads-de-arquivos)
- [Arquitetura (Controllers, Views, Middlewares)](#arquitetura-controllers-views-middlewares)
- [Troubleshooting](#troubleshooting)
- [Boas práticas e segurança](#boas-práticas-e-segurança)
- [Roadmap](#roadmap)

---

## Visão geral

O projeto tem 3 áreas principais:

1. **Admin**  
   Faz gestão do sistema: instituições (tenants), usuários, documentos, atividades etc.

2. **Customer (Cliente)**  
   Área onde o cliente **edita e publica** documentos (editor + listagem + visualização).

3. **API interna (AJAX)**  
   Endpoints em `/public/api/*` para carregar/salvar/excluir documentos e listar atividades.

O sistema usa:
- **Sessão + middleware de autenticação** para proteger páginas
- **Multi-tenancy** para isolar dados por instituição (via `tenant_id`)
- **Views** em `app/Views/*`, com includes reutilizáveis em `includes/*`

---

## Stack e dependências

- **PHP** (recomendado: 8.0+)
- **MySQL/MariaDB**
- **Apache** (XAMPP)
- **Composer**
- Dependência principal:
  - `vlucas/phpdotenv` (carrega variáveis do `.env`)

---

## Estrutura do projeto

> **Importante:** o **DocumentRoot** recomendado do Apache é a pasta `public/`.  
> Isso evita expor `app/`, `config/`, `db/` e `vendor/` diretamente.

### Pastas principais

- `public/`  
  “Web root” (tudo que o navegador acessa diretamente).
  - Páginas públicas e rotas: `index.php`, `login.php`, `logout.php`, `menu.php`, etc.
  - Sub-áreas:
    - `public/admin/*` (páginas admin)
    - `public/customer/*` (páginas customer)
    - `public/api/*` (endpoints AJAX)
    - `public/assets/*` (css/js)
    - `public/uploads/*` (uploads)
- `app/`  
  Código “interno” (não deve ser exposto na web).
  - `app/init.php` (bootstrap + DB + env)
  - `app/bootstrap.php` (bootstrap do app, autoload, dotenv etc.)
  - `app/Controllers/*` (lógica de páginas)
  - `app/Middlewares/*` (Auth/Tenant)
  - `app/Views/*` (templates)
- `includes/`  
  Partes reutilizáveis de layout: headers, navs, footers.
- `config/`  
  Config de base de dados (ex.: `config/database.php`)
- `db/`  
  Script SQL exportado: `db/peticao.sql`
- `vendor/`  
  Dependências instaladas pelo Composer (não editar manualmente).
- `.env`  
  Config local (não commitar em repositórios públicos).
- `composer.json` / `composer.lock`  
  Dependências e lock de versão.

---

## Como rodar localmente (XAMPP)

### 1) Pré-requisitos
- Ative **Apache** e **MySQL** no XAMPP.
- Garanta que o PHP do XAMPP está sendo usado (PHP 8+ recomendado).
- Tenha o **Composer** instalado.

### 2) Instalar dependências
No terminal, dentro da pasta do projeto:

```bash
composer install
```

Isso cria/atualiza a pasta `vendor/` com o autoload e o `phpdotenv`.

### 3) Configurar VirtualHost (recomendado)
Configure um host local apontando o DocumentRoot para `...\peticaosaas\public`.

Exemplo (Apache `httpd-vhosts.conf`):

```apache
<VirtualHost *:80>
  ServerName peticaosaas.local
  DocumentRoot "C:/xampp/htdocs/peticaosaas/public"

  <Directory "C:/xampp/htdocs/peticaosaas/public">
    AllowOverride All
    Require all granted
  </Directory>
</VirtualHost>
```

No `hosts` do Windows (`C:\Windows\System32\drivers\etc\hosts`):

```
127.0.0.1 peticaosaas.local
```

Reinicie o Apache.

> Se você **não** usar VirtualHost, você pode acessar via `http://localhost/peticaosaas/public/`, mas o ideal é manter `public/` como raiz.

---

## Configuração do `.env`

Você já possui um `.env` no projeto. Em geral, ele guarda as variáveis do banco e do app.

> **Dica:** confira `config/database.php` e `app/init.php` para ver os nomes exatos das variáveis esperadas.

Exemplo comum de `.env`:

```env
APP_ENV=local
APP_DEBUG=1
APP_URL=http://peticaosaas.local

DB_HOST=localhost
DB_NAME=peticao
DB_USER=peticao
DB_PASS=senha_aqui
DB_CHARSET=utf8mb4
```

Regras:
- **Não commite `.env`** em repositórios públicos.
- Se quiser, crie um `.env.example` para compartilhar com o time.

---

## Banco de dados

O script de export está em:

- `db/peticao.sql`

### Importar no MySQL
1. Crie o banco (se necessário) e importe:

```sql
CREATE DATABASE peticao CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

2. Importe o arquivo `db/peticao.sql` no phpMyAdmin **ou** via terminal:

```bash
mysql -u root -p peticao < db/peticao.sql
```

> O schema real (tabelas/colunas) está no `db/peticao.sql`.  
> Pelo código do login, é esperado que exista uma tabela `users` com colunas como:
`id, name, email, password_hash, role, tenant_id, status` (pode haver mais).

---

## Rotas/páginas principais

> Todas as rotas abaixo assumem que seu domínio aponta para `public/`.

### Público / Autenticação
- `/index.php` — entrada do sistema
- `/login.php` — login
- `/logout.php` — logout
- `/registro.php` — registro (se estiver habilitado)

### Customer
- `/customer/index.php` — dashboard
- `/customer/documents.php` — lista de documentos do customer
- `/customer/document_view.php` — visualizar documento
- `/customer/editor.php` — editor (criar/editar/publicar)
- `/customer/settings.php` — configurações (se aplicável)

### Admin
- `/admin/index.php` — dashboard admin
- `/admin/institutions.php` — lista de instituições
- `/admin/users.php` — lista de usuários
- `/admin/documents.php` — documentos (visão admin)
- `/admin/activities.php` — atividades
- Outros: `institution_create.php`, `institution_edit.php`, `user_create.php`, etc.

### API (AJAX)
- `/api/salvar_documento.php`
- `/api/carregar_documento.php`
- `/api/excluir_documento.php`
- Admin:
  - `/api/admin_users.php`, `/api/admin_documents.php`, etc.
- Instituição:
  - `/api/inst_users.php`, `/api/inst_documents.php`, etc.

---

## Uploads de arquivos

Uploads aparecem em:

- `public/uploads/`
- **e também** foi visto `public/public/uploads/` (duplicado)

Isso normalmente acontece quando:
- o script de upload está montando o caminho relativo errado (ex.: `public/public/uploads`)
- o DocumentRoot não está apontando para `public/` e o projeto tenta “compensar” no path

### Recomendação
- Padronize para **um único diretório**: `public/uploads/`
- Garanta que o upload salva usando um caminho absoluto baseado no `__DIR__` do script **ou** uma constante do projeto.

Exemplo de ideia (conceito):
- `UPLOAD_DIR = <raiz do projeto>/public/uploads`
- URL pública: `/uploads/<arquivo>`

> Em produção, sempre valide extensão/MIME, tamanho e permissões.

---

## Arquitetura (Controllers, Views, Middlewares)

### 1) Inicialização do app
Pontos comuns:
- `public/*.php` chama `app/init.php`
- `app/init.php` prepara:
  - Autoload do Composer (`vendor/autoload.php`)
  - Carregamento do `.env`
  - Conexão PDO (MySQL)
  - Helpers/Middlewares

### 2) Controllers
Em `app/Controllers/`:
- `LoginController.php` — login/validação/redirect
- `AdminController.php` — páginas admin
- `DocumentController.php` — documentos (CRUD)
- `InstitutionController.php` — instituições
- `UserController.php` — usuários

A ideia é:
- Controller recebe `PDO $db`
- valida permissões/tenant
- carrega uma View em `app/Views/...`

### 3) Views + Layout (includes)
Views em `app/Views/*`:
- `app/Views/auth/*`
- `app/Views/admin/*`
- `app/Views/customer/*`
- `app/Views/system/*`

Includes reutilizáveis:
- `includes/header.php` / `includes/footer.php`
- `includes/admin_header.php`, `includes/admin_nav.php`, `includes/admin_footer.php`

### 4) Middlewares
Em `app/Middlewares/`:
- `Auth.php` — garante que usuário está logado e tem o papel correto (ex.: `require_role(['admin'])`)
- `Tenant.php` — garante isolamento por `tenant_id` (multi-tenant)

---

## Troubleshooting

### 1) “Cannot redeclare h()”
Erro típico quando a função helper é declarada em mais de um arquivo (ex.: na View e no `includes/header.php`).

**Como resolver (padrão simples):**
- Declare helpers **uma vez** (ex.: em um arquivo `app/helpers.php`) e inclua em um único ponto (`app/init.php`).
- Ou use proteção:

```php
if (!function_exists('h')) {
  function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
}
```

### 2) Upload caiu em `public/public/uploads`
- Ajuste o path no `upload.php` para usar caminho absoluto baseado na raiz do projeto.
- Garanta que o Apache aponta para `public/` como DocumentRoot.

### 3) “PDO não disponível”
Se alguma página diz que `$pdo` não está disponível:
- confira `app/init.php` — ele deve retornar/atribuir o `PDO` corretamente
- e confira se a página inclui o init certo (ex.: `require __DIR__ . '/../../app/init.php';`)

### 4) Login não redireciona
Verifique:
- se há **BOM/saída antes do header()** (especialmente em arquivos PHP antigos)
- se `session_start()` está sendo chamado antes
- se o `LoginController` está retornando corretamente resposta para AJAX vs não-AJAX

---

## Boas práticas e segurança

- Nunca exponha `app/`, `config/`, `db/` e `.env` via web.  
  ✅ Use `public/` como web root.
- `.env` deve estar no `.gitignore`.
- Uploads:
  - validar extensão + MIME
  - limitar tamanho
  - renomear arquivo (já está renomeando com `upload_xxx...`)
  - bloquear execução de PHP em pasta de uploads (via `.htaccess` em Apache)
- Logs:
  - em produção, não exibir erros na tela (`APP_DEBUG=0`)
- Senhas:
  - usar `password_hash()` e `password_verify()` (aparenta ser o caso com `password_hash` no banco)

---


## Roadmap (sugestões)

- Centralizar helpers (h/e) e padronizar includes
- Padronizar rotas e remover duplicações (`public/` vs raiz)
- Padronizar upload path e URL final
- Adicionar migrations (opcional) ou versão do schema
- Melhorar separação “domain/service” para reduzir lógica em Controllers

---

## Licença

Este projeto está sob a licença **MIT**. Veja o arquivo `LICENSE`.
