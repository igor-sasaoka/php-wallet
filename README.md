# PHP Wallet

Sistema de carteira digital desenvolvido em PHP com Laravel e React.

## Requisitos de Sistema

- **PHP:** 8.2 ou superior
- **Laravel:** 12.x
- **MySQL:** 8.0
- **Node.js:** 20 ou superior
- **pnpm:** Gerenciador de pacotes (não utiliza npm por questões de segurança)
- **Composer:** Gerenciador de dependências PHP
- **Docker:** [opcional] Para bancos de dados de desenvolvimento e teste

## Instalação

### 1. Clonar Repositório

```bash
git clone git@github.com:igor-sasaoka/php-wallet.git
cd php-wallet
```

### 2. Instalar Dependências

```bash
composer install
pnpm install
```

### 3. Configurar Ambiente

```bash
cp .env.example .env
php artisan key:generate
```

Edite o arquivo `.env` e configure a conexão com MySQL:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=myapp_dev
DB_USERNAME=devuser
DB_PASSWORD=devpassword123
```

## Executar com Docker

### Iniciar Containers MySQL

```bash
# Iniciar ambos os containers (desenvolvimento e testes)
docker compose up -d

# Ou iniciar apenas desenvolvimento
docker compose up -d mysql

# Ou iniciar apenas testes
docker compose up -d mysql-test
```

### Configuração dos Containers

**MySQL Desenvolvimento:**
- Container: `mysql-dev`
- Porta: `3306`
- Database: `myapp_dev`
- Usuário: `devuser`
- Senha: `devpassword123`

**MySQL Testes:**
- Container: `mysql-test`
- Porta: `3307`
- Database: `myapp_test`
- Usuário: `testuser`
- Senha: `testpassword123`

### Parar Containers

```bash
docker compose down
```

## Configurar Banco de Dados
A conta do sistema é usada para registrar as entradas para depósito. É opcional rodar o seeder, pois ela será criada
no fluxo de depósito, caso não exista.

```bash
# Executar migrations
php artisan migrate

# Executar seeders (cria conta do sistema)
php artisan db:seed --class=SystemAccountSeeder
```

## Executar Aplicação Localmente

### Modo Desenvolvimento

```bash
composer run dev
```
Acesse: `http://localhost:8000`

## Executar Testes

```bash
# Executar todos os testes
php artisan test

# Executar testes específicos
php artisan test --filter=NomeDoTeste
```

**Nota:** Os testes utilizam o container `mysql-test` na porta `3307` e não impactam no banco de desenvolvimento.
