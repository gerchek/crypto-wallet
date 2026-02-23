# Crypto Wallet Balance Module

Модуль учета крипто-баланса пользователя на Laravel 11. Позволяет безопасно зачислять и списывать средства с учетом рисков финансовых систем.

## Запуск проекта

```bash
# Клонировать репозиторий
git clone <repo-url> && cd crypto-wallet

# Скопировать env (уже настроен для Docker)
cp .env.example .env

# Запустить контейнеры
docker compose up -d --build

# Выполнить миграции и сидер
docker compose exec app php artisan migrate --seed
```

API доступен на `http://localhost:8080/api/`.

## Архитектура

```
app/
├── Models/
│   ├── User.php              # Пользователь
│   ├── Wallet.php            # Кошелек (balance + locked_balance)
│   └── Transaction.php       # Транзакция (deposit/withdraw)
├── Enums/
│   ├── TransactionType.php   # deposit | withdraw
│   └── TransactionStatus.php # pending | confirmed | failed
├── Services/
│   └── WalletService.php     # Бизнес-логика (deposit, withdraw)
├── Http/
│   ├── Controllers/Api/
│   │   └── WalletController.php
│   └── Requests/
│       ├── DepositRequest.php
│       └── WithdrawRequest.php
└── Exceptions/
    └── InsufficientBalanceException.php
```

### Слои

- **Controller** — валидация входных данных, HTTP-ответы
- **Service** — бизнес-логика, работа с БД транзакциями
- **Model** — Eloquent модели, связи, кастинг типов

## Реализация рисков

| Риск | Решение |
|------|---------|
| **Race conditions** | `SELECT FOR UPDATE` (`lockForUpdate()`) — блокировка строки кошелька на уровне БД при любой операции с балансом |
| **Double spending** | Проверка `available_balance = balance - locked_balance` под блокировкой. Средства блокируются (`locked_balance`) до подтверждения вывода |
| **Idempotency** | Уникальный `idempotency_key` в таблице `transactions`. Повторный запрос с тем же ключом возвращает существующую транзакцию, а не создает дубль |
| **Atomicity** | Все операции обернуты в `DB::transaction()` — при любой ошибке все изменения откатываются |
| **Точность вычислений** | `decimal(28,8)` в БД + `bcmath` функции (`bcadd`, `bcsub`, `bccomp`) для арифметики — без потерь точности на float |
| **Блокировка средств** | При выводе сумма сначала блокируется в `locked_balance`, затем списывается. Это предотвращает использование одних и тех же средств в нескольких параллельных запросах |

### Поток вывода средств (withdraw)

```
1. Блокировка строки кошелька (SELECT FOR UPDATE)
2. Проверка: balance - locked_balance >= amount
3. locked_balance += amount (резервирование)
4. Создание транзакции (status: pending)
5. balance -= amount, locked_balance -= amount (подтверждение)
6. Транзакция → status: confirmed
7. COMMIT
```

## API

### GET /api/wallet

Получить кошельки пользователя.

```bash
curl "http://localhost:8080/api/wallet?user_id=1"
```

Ответ:
```json
{
  "wallets": [
    {
      "id": 1,
      "currency": "BTC",
      "balance": "1.00000000",
      "locked_balance": "0.00000000",
      "available_balance": "1.00000000"
    }
  ]
}
```

### POST /api/deposit

Зачислить средства на кошелек.

```bash
curl -X POST http://localhost:8080/api/deposit \
  -H "Content-Type: application/json" \
  -d '{
    "wallet_id": 1,
    "amount": "1.5",
    "idempotency_key": "dep-001",
    "tx_hash": "0xabc123..."
  }'
```

Ответ:
```json
{
  "transaction": {
    "id": 1,
    "wallet_id": 1,
    "type": "deposit",
    "amount": "1.50000000",
    "status": "confirmed",
    "tx_hash": "0xabc123...",
    "idempotency_key": "dep-001"
  },
  "wallet_balance": "1.50000000"
}
```

### POST /api/withdraw

Списать средства с кошелька.

```bash
curl -X POST http://localhost:8080/api/withdraw \
  -H "Content-Type: application/json" \
  -d '{
    "wallet_id": 1,
    "amount": "0.5",
    "idempotency_key": "wd-001"
  }'
```

Ответ (успех):
```json
{
  "transaction": {
    "id": 2,
    "wallet_id": 1,
    "type": "withdraw",
    "amount": "0.50000000",
    "status": "confirmed",
    "idempotency_key": "wd-001"
  },
  "wallet_balance": "1.00000000"
}
```

Ответ (недостаточно средств):
```json
{
  "error": "Insufficient balance. Available: 1.00000000, requested: 2.00000000"
}
```

## Docker

| Контейнер | Образ | Порт |
|-----------|-------|------|
| wallet-app | PHP 8.3 FPM Alpine | 9000 (internal) |
| wallet-nginx | Nginx Alpine | 8080 → 80 |
| wallet-db | PostgreSQL 16 Alpine | 5432 |

## Технические решения

- **PHP 8.3** — enums, readonly properties, named arguments
- **PostgreSQL** — надежный выбор для финансовых систем, поддержка `SELECT FOR UPDATE`
- **bcmath** — точная арифметика без плавающей точки
- **Laravel 11** — минимальная конфигурация, встроенные DB транзакции и миграции
