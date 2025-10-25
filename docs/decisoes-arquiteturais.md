# Decisões Arquiteturais - Sistema de Wallet PHP

## Índice

1. [Sistema de Idempotência](#sistema-de-idempotência)
2. [Arquitetura de Bookkeeping/Ledger](#arquitetura-de-bookkeepingledger)
3. [Análise de Índices do Banco de Dados](#análise-de-índices-do-banco-de-dados)
4. [Inconsistências Identificadas](#inconsistências-identificadas)

---

## Sistema de Idempotência

### Visão Geral

O sistema implementa idempotência para operações críticas (depósitos e transferências) usando chaves UUID v4 únicas fornecidas pelo cliente. A implementação prioriza **prevenção de duplicação** sobre **cache de respostas**.

### Decisão: Metadata-Only Storage (Sem Cache de Payload)

**Trade-off Principal**: Armazenamos apenas **metadados mínimos** sobre o resultado da operação, não o payload completo da resposta.

#### Vantagens

- **Performance**: Menor uso de armazenamento no banco de dados
- **Privacidade**: Não armazenamos dados sensíveis da resposta
- **Escalabilidade**: Tabela de idempotência permanece compacta
- **Manutenção**: Limpeza automática mais eficiente

#### Desvantagens

- **Experiência do Usuário**: Em requisições duplicadas, não retornamos o payload original
- **Comportamento**: Requisições duplicadas redirecionam para o dashboard com mensagem informativa

### Implementação

```php
// Armazenamento mínimo em HandleIdempotency.php
private function extractOutcomeMetadata(SymfonyResponse $response): array
{
    return [
        'status_code' => $response->getStatusCode(),
        'success' => $response->getStatusCode() >= 200 && $response->getStatusCode() < 300
    ];
}
```

### Fluxo de Idempotência - Requisição Nova

```mermaid
sequenceDiagram
    participant Cliente
    participant Middleware as HandleIdempotency
    participant Service as IdempotencyService
    participant DB as Database
    participant Controller
    
    Cliente->>Middleware: POST /wallet/deposit<br/>Header: Idempotency-Key: uuid
    Middleware->>Service: extractKeyFromRequest()
    Service-->>Middleware: UUID extraído
    
    Middleware->>Service: validateUuidFormat(uuid)
    Service-->>Middleware: Válido
    
    Middleware->>Service: checkIdempotency(uuid, user_id, action)
    Service->>DB: SELECT * FROM idempotency_keys<br/>WHERE key = ? AND user_id = ?
    DB-->>Service: NULL (chave não existe)
    Service-->>Middleware: null (requisição nova)
    
    Middleware->>Controller: Processar requisição
    Controller->>DB: BEGIN TRANSACTION
    Controller->>DB: Executar lógica de negócio
    DB-->>Controller: Sucesso
    Controller->>DB: COMMIT
    Controller-->>Middleware: Response (status 200)
    
    Middleware->>Service: storeIdempotency(uuid, metadata)
    Service->>DB: INSERT INTO idempotency_keys<br/>(key, user_id, action, metadata)
    DB-->>Service: Sucesso
    
    Middleware-->>Cliente: Response 200 OK
```

### Fluxo de Idempotência - Requisição Duplicada

```mermaid
sequenceDiagram
    participant Cliente
    participant Middleware as HandleIdempotency
    participant Service as IdempotencyService
    participant DB as Database
    
    Cliente->>Middleware: POST /wallet/deposit<br/>Header: Idempotency-Key: uuid-existente
    Middleware->>Service: extractKeyFromRequest()
    Service-->>Middleware: UUID extraído
    
    Middleware->>Service: checkIdempotency(uuid, user_id, action)
    Service->>DB: SELECT * FROM idempotency_keys<br/>WHERE key = ? AND user_id = ?
    DB-->>Service: Registro encontrado
    
    Service->>Service: Verificar expiração
    alt Chave expirada
        Service-->>Middleware: IdempotencyKeyExpiredException
        Middleware-->>Cliente: 410 Gone - Chave expirada
    else Chave válida
        Service-->>Middleware: metadata: {status_code, success}
        Middleware->>Middleware: handleDuplicateRequest()
        Middleware-->>Cliente: 302 Redirect to dashboard<br/>Header: X-Idempotency-Replay: true<br/>Message: "Ação já processada"
    end
```

### Estrutura da Tabela

```sql
CREATE TABLE idempotency_keys (
    id BIGINT UNSIGNED PRIMARY KEY,
    key VARCHAR(255) NOT NULL,
    user_id BIGINT UNSIGNED NOT NULL,
    action VARCHAR(50) NOT NULL,
    request_payload JSON NOT NULL,
    response_body LONGTEXT NOT NULL,  -- Contém apenas metadata JSON
    status_code SMALLINT UNSIGNED NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMP NOT NULL,
    
    UNIQUE KEY unique_key_per_user (key, user_id),
    INDEX idx_user_created (user_id, created_at),
    INDEX idx_expires_at (expires_at),
    INDEX idx_action (action),
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
```

### Rate Limiting

- **Limite**: 60 requisições por usuário por hora
- **Objetivo**: Prevenir abuso de criação de chaves de idempotência
- **Implementação**: Conta registros recentes na tabela `idempotency_keys`

### Limpeza Automática

```bash
# Comando agendado (schedule)
php artisan idempotency:cleanup
```

- **Frequência**: Diária
- **Ação**: Remove chaves expiradas (>24h)
- **Batch Size**: 1000 registros por execução

---

## Arquitetura de Bookkeeping/Ledger

### Visão Geral

Sistema de contabilidade por **partida dobrada** (double-entry bookkeeping) que garante integridade financeira através de:

1. Transações atômicas no banco de dados
2. Locks pessimistas para prevenir race conditions
3. Validação de balanço em cada transação

### Princípios da Partida Dobrada

Cada transação financeira possui **exatamente 2 lançamentos** (entries):
- **Débito** (valor positivo): entrada de dinheiro em uma conta
- **Crédito** (valor negativo): saída de dinheiro de uma conta
- **Soma**: Sempre deve ser zero (Σ entries = 0)

### Modelo de Dados

```mermaid
erDiagram
    LEDGER_TRANSACTIONS ||--o{ LEDGER_ENTRIES : contains
    ACCOUNTS ||--o{ LEDGER_ENTRIES : has
    USERS ||--o| ACCOUNTS : owns
    
    LEDGER_TRANSACTIONS {
        bigint id PK
        enum type "deposit, transfer"
        json metadata
        timestamp created_at
        timestamp updated_at
    }
    
    LEDGER_ENTRIES {
        bigint id PK
        bigint transaction_id FK
        bigint account_id FK
        bigint amount "positivo=débito, negativo=crédito"
        timestamp created_at
        timestamp updated_at
    }
    
    ACCOUNTS {
        bigint id PK
        bigint user_id FK "nullable para conta system"
        string account_number UK
        enum account_type "user, system"
        enum status "active, suspended, closed"
        bigint balance "cache calculado"
        timestamp created_at
        timestamp updated_at
        timestamp deleted_at
    }
```

### Prevenção de Race Conditions

#### Estratégia: Pessimistic Locking + Transaction Isolation

```php
// AccountRepository.php - Lock em ordem para prevenir deadlock
public function lockForUpdateMultiple(int $accountId1, int $accountId2): Collection
{
    // IDs ordenados previnem deadlocks
    $ids = [$accountId1, $accountId2];
    sort($ids);
    
    return Account::whereIn('id', $ids)
        ->lockForUpdate()  // SELECT ... FOR UPDATE
        ->get();
}
```

**Por que funciona:**
1. **Lock Exclusivo**: `FOR UPDATE` bloqueia as linhas até o COMMIT
2. **Ordem Consistente**: Ordenação de IDs previne deadlocks circulares
3. **Isolation Level**: `READ COMMITTED` (padrão MySQL) + locks

### Fluxo de Depósito

```mermaid
sequenceDiagram
    participant Cliente
    participant Controller
    participant LedgerService
    participant DB as Database
    participant SystemAccount as Conta Sistema
    participant UserAccount as Conta Usuário
    
    Cliente->>Controller: POST /wallet/deposit<br/>{amount: 10000}
    Controller->>LedgerService: createDeposit(accountId, 10000)
    
    LedgerService->>DB: BEGIN TRANSACTION
    
    LedgerService->>DB: SELECT * FROM accounts<br/>WHERE id = accountId<br/>FOR UPDATE
    DB-->>LedgerService: Account (LOCKED)
    
    LedgerService->>LedgerService: Validar conta ativa
    
    LedgerService->>DB: INSERT INTO ledger_transactions<br/>(type='deposit', metadata)
    DB-->>LedgerService: transaction_id
    
    LedgerService->>DB: INSERT INTO ledger_entries<br/>(transaction_id, account_id=user, amount=+10000)
    LedgerService->>DB: INSERT INTO ledger_entries<br/>(transaction_id, account_id=system, amount=-10000)
    
    LedgerService->>LedgerService: validateTransactionBalance()<br/>Soma = 0? ✓<br/>Count = 2? ✓
    
    LedgerService->>DB: UPDATE accounts<br/>SET balance = balance + 10000<br/>WHERE id = accountId
    
    LedgerService->>DB: COMMIT
    DB-->>LedgerService: Sucesso
    
    LedgerService-->>Controller: LedgerTransaction
    Controller-->>Cliente: 200 OK {transaction_id, balance}
```

### Fluxo de Transferência

```mermaid
sequenceDiagram
    participant Cliente
    participant Controller
    participant LedgerService
    participant DB as Database
    
    Cliente->>Controller: POST /wallet/transfer<br/>{to_account, amount: 5000}
    Controller->>LedgerService: createTransfer(fromId, toId, 5000)
    
    LedgerService->>DB: BEGIN TRANSACTION
    
    Note over LedgerService,DB: Lock em ordem crescente de ID
    LedgerService->>LedgerService: Sort IDs: [fromId, toId]
    LedgerService->>DB: SELECT * FROM accounts<br/>WHERE id IN (ids)<br/>FOR UPDATE
    DB-->>LedgerService: Both Accounts (LOCKED)
    
    LedgerService->>LedgerService: Validar contas ativas
    LedgerService->>LedgerService: Validar saldo suficiente<br/>fromAccount.balance >= 5000
    
    alt Saldo insuficiente
        LedgerService->>DB: ROLLBACK
        LedgerService-->>Controller: InsufficientFundsException
        Controller-->>Cliente: 422 Saldo insuficiente
    else Saldo OK
        LedgerService->>DB: INSERT INTO ledger_transactions<br/>(type='transfer', metadata)
        DB-->>LedgerService: transaction_id
        
        LedgerService->>DB: INSERT INTO ledger_entries<br/>(transaction_id, account_id=from, amount=-5000)
        LedgerService->>DB: INSERT INTO ledger_entries<br/>(transaction_id, account_id=to, amount=+5000)
        
        LedgerService->>LedgerService: validateTransactionBalance()<br/>Soma = 0? ✓<br/>Count = 2? ✓
        
        LedgerService->>DB: UPDATE accounts SET balance = balance - 5000<br/>WHERE id = fromId
        LedgerService->>DB: UPDATE accounts SET balance = balance + 5000<br/>WHERE id = toId
        
        LedgerService->>DB: COMMIT
        DB-->>LedgerService: Sucesso
        
        LedgerService-->>Controller: LedgerTransaction
        Controller-->>Cliente: 200 OK {transaction_id}
    end
```

### Garantias de Integridade

#### 1. Validação de Balanço

```php
// LedgerService.php
private function validateTransactionBalance(LedgerTransaction $transaction, $entries): void
{
    $sum = $entries->sum('amount');
    
    if ($sum !== 0) {
        throw new LedgerImbalanceException(
            "Transação {$transaction->id} não está balanceada. " .
            "Soma dos lançamentos: {$sum}, Esperado: 0."
        );
    }
    
    if ($entries->count() !== 2) {
        throw new LedgerImbalanceException(
            "Transação {$transaction->id} deve ter exatamente 2 lançamentos."
        );
    }
}
```

#### 2. Constraint no Banco

```sql
-- ledger_entries migration
ALTER TABLE ledger_entries 
ADD CONSTRAINT chk_amount_not_zero 
CHECK (amount <> 0);
```

#### 3. Foreign Key Constraints

```sql
-- Previne deleção de dados referenciados
FOREIGN KEY (transaction_id) REFERENCES ledger_transactions(id) ON DELETE RESTRICT
FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE RESTRICT
```

### Reconciliação

O sistema permite reconciliar o saldo calculado com o ledger:

```php
// Saldo na tabela accounts (cache)
$cachedBalance = $account->balance;

// Saldo calculado do ledger (fonte da verdade)
$ledgerBalance = $ledgerService->getAccountBalanceFromLedger($accountId);

// Devem ser iguais
assert($cachedBalance === $ledgerBalance);
```

---

## Análise de Índices do Banco de Dados

### Tabela: `idempotency_keys`

#### Índices Criados

```sql
-- Índice único composto
UNIQUE KEY unique_key_per_user (key, user_id)

-- Índices de performance
INDEX idx_user_created (user_id, created_at)
INDEX idx_expires_at (expires_at)
INDEX idx_action (action)
```

#### Análise de Uso

| Índice | Query Beneficiada | Justificativa |
|--------|-------------------|---------------|
| `unique_key_per_user` | `WHERE key = ? AND user_id = ?` | **Busca primária** - Verifica se chave já existe (checkIdempotency). Composto garante unicidade por usuário |
| `idx_user_created` | `WHERE user_id = ? AND created_at > ?` | **Rate limiting** - Conta requisições recentes por usuário em janela temporal |
| `idx_expires_at` | `WHERE expires_at < NOW()` | **Limpeza** - Encontra chaves expiradas para deleção em batch |
| `idx_action` | `WHERE action = ?` | **Analytics** - Permite consultas por tipo de ação (deposit/transfer) |

#### Performance Esperada

- **Busca de chave**: O(1) via índice único composto
- **Rate limit check**: O(log n) via índice (user_id, created_at)
- **Cleanup batch**: O(log n) + scan linear limitado

### Tabela: `ledger_transactions`

#### Índices Criados

```sql
INDEX idx_type (type)
INDEX idx_created_at (created_at)
INDEX idx_type_created (type, created_at)
```

#### Análise de Uso

| Índice | Query Beneficiada | Justificativa |
|--------|-------------------|---------------|
| `idx_type` | `WHERE type = 'deposit'` | Filtro por tipo de transação |
| `idx_created_at` | `ORDER BY created_at DESC` | Listagem cronológica de transações |
| `idx_type_created` | `WHERE type = ? ORDER BY created_at` | **Composto otimizado** - Filtro + ordenação em uma única passagem |

**Observação**: O índice composto `idx_type_created` **cobre** os casos de uso dos índices individuais, tornando-os potencialmente redundantes.

### Tabela: `ledger_entries`

#### Índices Criados

```sql
INDEX idx_transaction_id (transaction_id)
INDEX idx_account_id (account_id)
INDEX idx_account_created (account_id, created_at)

-- Foreign keys automáticos
FOREIGN KEY (transaction_id) REFERENCES ledger_transactions(id)
FOREIGN KEY (account_id) REFERENCES accounts(id)
```

#### Análise de Uso

| Índice | Query Beneficiada | Justificativa |
|--------|-------------------|---------------|
| `idx_transaction_id` | `WHERE transaction_id = ?` | Buscar entries de uma transação específica. **FK já cria índice** |
| `idx_account_id` | `WHERE account_id = ?` | Buscar todas entries de uma conta. **FK já cria índice** |
| `idx_account_created` | `WHERE account_id = ? ORDER BY created_at` | **Histórico da conta** - Lista transações de uma conta em ordem cronológica |

**Observação**: Os índices em `transaction_id` e `account_id` são **redundantes** pois as foreign keys já criam índices automaticamente no MySQL/InnoDB.

### Tabela: `accounts`

#### Índices Criados

```sql
INDEX idx_user_id (user_id)
INDEX idx_account_number (account_number)
INDEX idx_account_type_status (account_type, status)

-- Constraints
UNIQUE (user_id)  -- Um usuário = uma conta
UNIQUE (account_number)
FOREIGN KEY (user_id) REFERENCES users(id)
```

#### Análise de Uso

| Índice | Query Beneficiada | Justificativa |
|--------|-------------------|---------------|
| `idx_user_id` | `WHERE user_id = ?` | **Busca principal** - Encontrar conta do usuário. **UNIQUE já cria índice** |
| `idx_account_number` | `WHERE account_number = ?` | Busca por número da conta. **UNIQUE já cria índice** |
| `idx_account_type_status` | `WHERE account_type = 'user' AND status = 'active'` | **Queries administrativas** - Listar contas por tipo e status |


## Próximos Passos

### 1. Melhorar Testes de Race Condition

**Problema Atual**: Os testes em [`RaceConditionTest.php`](tests/Feature/RaceConditionTest.php) executam operações **sequencialmente**, não testando concorrência real.

- Usar ```Symfony\Component\Process\Process```
- Usar **filas com workers paralelos**
- **Benchmarks com ferramentas externas** (Apache Bench, k6)

### 2. Sistema de Reversão de Transações

**Objetivo**: Permitir estorno de depósitos e transferências mantendo auditoria completa.

#### Mudanças na Arquitetura



#### Fluxo de Reversão

```mermaid
sequenceDiagram
    participant Usuario
    participant Controller
    participant LedgerService
    participant DB
    
    Usuario->>Controller: POST /wallet/reverse/{id}<br/>reason, Idempotency-Key
    
    Controller->>LedgerService: reverseTransaction(id, reason)
    
    LedgerService->>DB: BEGIN TRANSACTION
    LedgerService->>DB: SELECT * FROM ledger_transactions<br/>WHERE id = ? FOR UPDATE
    DB-->>LedgerService: Transação Original (LOCKED)
    
    LedgerService->>LedgerService: Validar canBeReversed()<br/>- Não revertida<br/>- Dentro da janela de tempo
    
    LedgerService->>DB: SELECT * FROM accounts<br/>WHERE id IN (ids) FOR UPDATE
    DB-->>LedgerService: Contas (LOCKED)
    
    LedgerService->>DB: INSERT INTO ledger_transactions<br/>(type='reversal_deposit', reverses_transaction_id)
    
    LedgerService->>DB: INSERT INTO ledger_entries<br/>(amounts invertidos)
    
    LedgerService->>DB: UPDATE accounts<br/>SET balance = balance + reversed_amounts
    
    LedgerService->>DB: UPDATE ledger_transactions<br/>SET reversed_at = NOW()<br/>WHERE id = original_id
    
    LedgerService->>DB: COMMIT
    
    LedgerService-->>Controller: Transação de Reversão
    Controller-->>Usuario: Redirect com sucesso
```

#### Benefícios da Abordagem

- ✅ **Imutabilidade**: Transações originais nunca são deletadas
- ✅ **Auditoria Completa**: Trilha clara de reversões
- ✅ **Idempotência**: Reversões usam o mesmo sistema
- ✅ **Balanço Garantido**: Mesmas validações de partida dobrada
- ✅ **Janela de Tempo**: Configurável via ambiente
- ✅ **Reconciliação**: Saldos sempre conferem com ledger