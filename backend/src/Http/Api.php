<?php

declare(strict_types=1);

namespace App\Http;

use App\Config\Database;
use App\Domain\CrudRepository;
use App\Support\Auth;
use App\Support\Audit;
use App\Support\Exporter;
use App\Support\Request;
use App\Support\Response;
use App\Support\Validator;
use PDO;
use RuntimeException;
use Throwable;

final class Api
{
    public function health(): void
    {
        Response::json(['status' => 'ok', 'service' => 'SalaoFlow API']);
    }

    public function login(): void
    {
        $payload = Request::json();
        $errors = Validator::validate($payload, [
            'email' => ['required'],
            'password' => ['required'],
        ]);

        if ($errors !== []) {
            Response::json(['message' => 'Dados invalidos.', 'errors' => $errors], 422);
        }

        $statement = Database::connection()->prepare('SELECT id, name, email, role, password_hash FROM users WHERE email = :email LIMIT 1');
        $statement->execute(['email' => $payload['email']]);
        $user = $statement->fetch();

        if ($user === false || !password_verify((string) $payload['password'], (string) $user['password_hash'])) {
            Response::json(['message' => 'Credenciais invalidas.'], 401);
        }

        $token = Auth::issueToken($user);
        unset($user['password_hash']);

        Audit::log($user, 'login', 'auth', (int) $user['id'], ['email' => $user['email']]);

        Response::json(['token' => $token, 'user' => $user]);
    }

    public function me(): void
    {
        Response::json(['user' => $this->requireAuth()]);
    }

    public function dashboard(): void
    {
        $this->requireAuth();
        $pdo = Database::connection();

        $stats = [
            'clients' => (int) $pdo->query('SELECT COUNT(*) FROM clients')->fetchColumn(),
            'professionals' => (int) $pdo->query('SELECT COUNT(*) FROM professionals')->fetchColumn(),
            'products' => (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn(),
            'appointments_today' => (int) $pdo->query('SELECT COUNT(*) FROM appointments WHERE DATE(starts_at) = CURDATE()')->fetchColumn(),
            'open_tabs' => (int) $pdo->query("SELECT COUNT(*) FROM tabs WHERE status = 'open'")->fetchColumn(),
            'receivable_total' => (float) ($pdo->query("SELECT COALESCE(SUM(amount), 0) FROM accounts_receivable WHERE status = 'pending'")->fetchColumn() ?: 0),
            'payable_total' => (float) ($pdo->query("SELECT COALESCE(SUM(amount), 0) FROM accounts_payable WHERE status = 'pending'")->fetchColumn() ?: 0),
        ];

        $appointments = $pdo->query(
            "SELECT a.starts_at, c.name AS client, s.name AS service, p.name AS professional
            FROM appointments a
            INNER JOIN clients c ON c.id = a.client_id
            INNER JOIN services s ON s.id = a.service_id
            INNER JOIN professionals p ON p.id = a.professional_id
            ORDER BY a.starts_at ASC
            LIMIT 5"
        )->fetchAll();

        Response::json(['summary' => $stats, 'appointments' => $appointments]);
    }

    public function modules(): void
    {
        $this->requireAuth();
        Response::json([
            'resources' => array_keys($this->resources()),
            'report_formats' => ['pdf', 'xlsx'],
            'payment_methods' => ['pix', 'credit_card', 'debit_card', 'cash', 'store_credit'],
        ]);
    }

    public function validateClient(): void
    {
        $payload = Request::json();
        $errors = Validator::validate($payload, [
            'name' => ['required'],
            'phone' => ['required', 'phone'],
            'cpf' => ['required', 'cpf'],
        ]);
        Response::json(['valid' => $errors === [], 'errors' => $errors], $errors === [] ? 200 : 422);
    }

    public function validateProfessional(): void
    {
        $payload = Request::json();
        $errors = Validator::validate($payload, [
            'name' => ['required'],
            'phone' => ['required', 'phone'],
            'document' => ['required'],
        ]);

        $document = preg_replace('/\D+/', '', (string) ($payload['document'] ?? ''));
        if (strlen($document) === 11) {
            $errors = array_merge_recursive($errors, Validator::validate(['document' => $payload['document']], ['document' => ['cpf']]));
        } elseif (strlen($document) === 14) {
            $errors = array_merge_recursive($errors, Validator::validate(['document' => $payload['document']], ['document' => ['cnpj']]));
        } else {
            $errors['document'][] = 'Documento deve ser CPF ou CNPJ valido.';
        }

        Response::json(['valid' => $errors === [], 'errors' => $errors], $errors === [] ? 200 : 422);
    }

    public function list(string $resource): void
    {
        $this->authorizeResource($resource, 'list');
        $repository = $this->repositoryFor($resource);
        Response::json(['data' => $repository->all($_GET['search'] ?? null)]);
    }

    public function show(string $resource, int $id): void
    {
        $this->authorizeResource($resource, 'show');
        $repository = $this->repositoryFor($resource);
        $record = $repository->find($id);
        if ($record === null) {
            Response::json(['message' => 'Registro nao encontrado.'], 404);
        }
        Response::json(['data' => $record]);
    }

    public function create(string $resource): void
    {
        $user = $this->authorizeResource($resource, 'create');
        $payload = Request::json();
        $errors = $this->validateResource($resource, $payload);
        if ($errors !== []) {
            Response::json(['message' => 'Dados invalidos.', 'errors' => $errors], 422);
        }

        $record = $this->repositoryFor($resource)->create($payload);
        Audit::log($user, 'create', $resource, isset($record['id']) ? (int) $record['id'] : null, ['payload' => $payload]);
        Response::json(['data' => $record], 201);
    }

    public function update(string $resource, int $id): void
    {
        $user = $this->authorizeResource($resource, 'update');
        $payload = Request::json();
        $errors = $this->validateResource($resource, $payload, false);
        if ($errors !== []) {
            Response::json(['message' => 'Dados invalidos.', 'errors' => $errors], 422);
        }

        $record = $this->repositoryFor($resource)->update($id, $payload);
        if ($record === null) {
            Response::json(['message' => 'Registro nao encontrado.'], 404);
        }

        Audit::log($user, 'update', $resource, $id, ['payload' => $payload]);
        Response::json(['data' => $record]);
    }

    public function delete(string $resource, int $id): void
    {
        $user = $this->authorizeResource($resource, 'delete');
        $this->repositoryFor($resource)->delete($id);
        Audit::log($user, 'delete', $resource, $id);
        Response::json(['deleted' => true]);
    }

    public function reports(): void
    {
        $this->requireRoles(['admin', 'manager']);
        $pdo = Database::connection();

        $payload = [
            'sales' => [
                'open_tabs' => (int) $pdo->query('SELECT COUNT(*) FROM tabs')->fetchColumn(),
                'tab_revenue' => (float) ($pdo->query('SELECT COALESCE(SUM(total_amount), 0) FROM tabs')->fetchColumn() ?: 0),
            ],
            'stock' => [
                'low_stock' => $pdo->query('SELECT id, name, stock_quantity, minimum_stock FROM products WHERE stock_quantity <= minimum_stock ORDER BY stock_quantity ASC')->fetchAll(),
            ],
            'finance' => [
                'receivable_pending' => (float) ($pdo->query("SELECT COALESCE(SUM(amount),0) FROM accounts_receivable WHERE status = 'pending'")->fetchColumn() ?: 0),
                'payable_pending' => (float) ($pdo->query("SELECT COALESCE(SUM(amount),0) FROM accounts_payable WHERE status = 'pending'")->fetchColumn() ?: 0),
                'pending_commissions' => (float) ($pdo->query("SELECT COALESCE(SUM(commission_amount),0) FROM commissions WHERE status = 'pending'")->fetchColumn() ?: 0),
            ],
        ];

        $format = is_string($_GET['format'] ?? null) ? $_GET['format'] : null;
        $reportName = is_string($_GET['report'] ?? null) ? $_GET['report'] : 'sales';

        if ($format !== null && in_array($reportName, ['sales', 'stock', 'finance'], true)) {
            Response::json(['export' => Exporter::export($format, $reportName, $this->reportRows($pdo, $reportName))]);
        }

        Response::json($payload);
    }

    public function addTabItem(int $tabId): void
    {
        $user = $this->requireRoles(['admin', 'manager', 'reception']);
        $payload = Request::json();
        $errors = Validator::validate($payload, [
            'item_type' => ['required'],
            'reference_id' => ['required'],
            'quantity' => ['required'],
        ]);

        if ($errors !== []) {
            Response::json(['message' => 'Dados invalidos.', 'errors' => $errors], 422);
        }

        $pdo = Database::connection();
        $tab = $this->findRow($pdo, 'SELECT * FROM tabs WHERE id = :id LIMIT 1', ['id' => $tabId]);
        if ($tab === null) {
            Response::json(['message' => 'Comanda nao encontrada.'], 404);
        }

        $quantity = (float) $payload['quantity'];
        if ($quantity <= 0) {
            Response::json(['message' => 'Quantidade deve ser maior que zero.'], 422);
        }

        $catalog = $this->resolveCatalogItem($pdo, (string) $payload['item_type'], (int) $payload['reference_id']);
        $professionalId = isset($payload['professional_id']) ? (int) $payload['professional_id'] : ($tab['professional_id'] !== null ? (int) $tab['professional_id'] : null);

        $pdo->beginTransaction();

        try {
            $statement = $pdo->prepare(
                'INSERT INTO tab_items (tab_id, item_type, reference_id, professional_id, description, quantity, unit_price, total_price)
                VALUES (:tab_id, :item_type, :reference_id, :professional_id, :description, :quantity, :unit_price, :total_price)'
            );

            $statement->execute([
                'tab_id' => $tabId,
                'item_type' => $payload['item_type'],
                'reference_id' => $payload['reference_id'],
                'professional_id' => $professionalId,
                'description' => $catalog['description'],
                'quantity' => $quantity,
                'unit_price' => $catalog['unit_price'],
                'total_price' => $catalog['unit_price'] * $quantity,
            ]);

            $this->refreshTabTotal($pdo, $tabId);
            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }

        Audit::log($user, 'add_item', 'tabs', $tabId, ['payload' => $payload]);
        Response::json(['data' => $this->getTabDetails($pdo, $tabId)], 201);
    }

    public function checkoutTab(int $tabId): void
    {
        $user = $this->requireRoles(['admin', 'manager', 'reception']);
        $payload = Request::json();
        $payments = $payload['payments'] ?? [];
        $discountAmount = (float) ($payload['discount_amount'] ?? 0);

        if (!is_array($payments) || $payments === []) {
            Response::json(['message' => 'Informe pelo menos um pagamento.'], 422);
        }

        $pdo = Database::connection();
        $tab = $this->findRow($pdo, 'SELECT * FROM tabs WHERE id = :id LIMIT 1', ['id' => $tabId]);
        if ($tab === null) {
            Response::json(['message' => 'Comanda nao encontrada.'], 404);
        }
        if ($tab['status'] !== 'open') {
            Response::json(['message' => 'Somente comandas abertas podem ser finalizadas.'], 422);
        }

        $items = $this->findAll($pdo, 'SELECT * FROM tab_items WHERE tab_id = :tab_id ORDER BY id ASC', ['tab_id' => $tabId]);
        if ($items === []) {
            Response::json(['message' => 'A comanda nao possui itens.'], 422);
        }

        $subtotal = array_reduce($items, static fn (float $carry, array $item): float => $carry + (float) $item['total_price'], 0.0);
        $total = max(0, $subtotal - $discountAmount);
        $paidAmount = array_reduce($payments, static fn (float $carry, array $payment): float => $carry + (float) ($payment['amount'] ?? 0), 0.0);

        if (abs($paidAmount - $total) > 0.01) {
            Response::json(['message' => 'A soma dos pagamentos deve ser igual ao total da comanda.'], 422);
        }

        $pdo->beginTransaction();

        try {
            foreach ($items as $item) {
                if ($item['item_type'] === 'product') {
                    $this->decreaseProductStock($pdo, (int) $item['reference_id'], (float) $item['quantity']);
                }
            }

            $saleStatement = $pdo->prepare(
                'INSERT INTO sales (tab_id, client_id, subtotal_amount, discount_amount, paid_amount, status, paid_at)
                VALUES (:tab_id, :client_id, :subtotal_amount, :discount_amount, :paid_amount, :status, :paid_at)'
            );
            $saleStatement->execute([
                'tab_id' => $tabId,
                'client_id' => $tab['client_id'],
                'subtotal_amount' => $subtotal,
                'discount_amount' => $discountAmount,
                'paid_amount' => $paidAmount,
                'status' => 'paid',
                'paid_at' => date('Y-m-d H:i:s'),
            ]);

            $saleId = (int) $pdo->lastInsertId();

            $paymentStatement = $pdo->prepare('INSERT INTO sale_payments (sale_id, method, amount) VALUES (:sale_id, :method, :amount)');
            foreach ($payments as $payment) {
                if (($payment['method'] ?? '') === 'store_credit') {
                    $receivableStatement = $pdo->prepare('INSERT INTO accounts_receivable (client_id, description, due_date, amount, status) VALUES (:client_id, :description, :due_date, :amount, :status)');
                    $receivableStatement->execute([
                        'client_id' => $tab['client_id'],
                        'description' => 'Fiado gerado pela comanda #' . $tabId,
                        'due_date' => date('Y-m-d', strtotime('+30 days')),
                        'amount' => $payment['amount'],
                        'status' => 'pending',
                    ]);

                    $creditStatement = $pdo->prepare('UPDATE clients SET customer_credit = customer_credit + :amount WHERE id = :id');
                    $creditStatement->execute(['amount' => $payment['amount'], 'id' => $tab['client_id']]);
                }

                $paymentStatement->execute([
                    'sale_id' => $saleId,
                    'method' => $payment['method'],
                    'amount' => $payment['amount'],
                ]);
            }

            $commissionStatement = $pdo->prepare(
                'INSERT INTO commissions (sale_id, professional_id, tab_item_id, commission_type, base_amount, commission_amount, status)
                VALUES (:sale_id, :professional_id, :tab_item_id, :commission_type, :base_amount, :commission_amount, :status)'
            );

            foreach ($items as $item) {
                $commission = $this->calculateCommission($pdo, $item, $saleId);
                if ($commission === null) {
                    continue;
                }

                $commissionStatement->execute($commission);
            }

            $updateTab = $pdo->prepare('UPDATE tabs SET status = :status, total_amount = :total_amount WHERE id = :id');
            $updateTab->execute([
                'status' => 'paid',
                'total_amount' => $total,
                'id' => $tabId,
            ]);

            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }

        Audit::log($user, 'checkout', 'tabs', $tabId, [
            'sale_id' => $saleId,
            'paid_amount' => $paidAmount,
            'discount_amount' => $discountAmount,
            'payments' => $payments,
        ]);

        Response::json([
            'data' => [
                'sale_id' => $saleId,
                'tab_id' => $tabId,
                'subtotal_amount' => $subtotal,
                'discount_amount' => $discountAmount,
                'paid_amount' => $paidAmount,
                'payments' => $payments,
            ],
        ]);
    }

    public function tabDetails(int $tabId): void
    {
        $this->requireRoles(['admin', 'manager', 'reception', 'professional']);
        Response::json(['data' => $this->getTabDetails(Database::connection(), $tabId)]);
    }

    public function auditLogs(): void
    {
        $this->requireRoles(['admin', 'manager']);
        $pdo = Database::connection();
        $sql = 'SELECT * FROM audit_logs WHERE 1 = 1';
        $params = [];

        if (isset($_GET['user_id']) && $_GET['user_id'] !== '') {
            $sql .= ' AND user_id = :user_id';
            $params['user_id'] = (int) $_GET['user_id'];
        }

        if (isset($_GET['resource']) && $_GET['resource'] !== '') {
            $sql .= ' AND resource = :resource';
            $params['resource'] = (string) $_GET['resource'];
        }

        if (isset($_GET['action']) && $_GET['action'] !== '') {
            $sql .= ' AND action = :action';
            $params['action'] = (string) $_GET['action'];
        }

        if (isset($_GET['date_from']) && $_GET['date_from'] !== '') {
            $sql .= ' AND created_at >= :date_from';
            $params['date_from'] = (string) $_GET['date_from'] . ' 00:00:00';
        }

        if (isset($_GET['date_to']) && $_GET['date_to'] !== '') {
            $sql .= ' AND created_at <= :date_to';
            $params['date_to'] = (string) $_GET['date_to'] . ' 23:59:59';
        }

        $sql .= ' ORDER BY id DESC LIMIT 100';
        $statement = $pdo->prepare($sql);
        $statement->execute($params);
        Response::json(['data' => $statement->fetchAll()]);
    }

    public function handleException(Throwable $exception): void
    {
        Response::json([
            'message' => 'Erro interno da aplicacao.',
            'error' => $exception->getMessage(),
        ], 500);
    }

    private function requireAuth(): array
    {
        $user = Auth::userFromToken(Request::bearerToken());
        if ($user === null) {
            Response::json(['message' => 'Nao autenticado.'], 401);
        }

        return $user;
    }

    private function requireRoles(array $roles): array
    {
        $user = $this->requireAuth();
        if (!in_array($user['role'] ?? '', $roles, true)) {
            Response::json(['message' => 'Permissao insuficiente.'], 403);
        }

        return $user;
    }

    private function authorizeResource(string $resource, string $action): array
    {
        $matrix = [
            'clients' => ['list' => ['admin', 'manager', 'reception'], 'show' => ['admin', 'manager', 'reception'], 'create' => ['admin', 'manager', 'reception'], 'update' => ['admin', 'manager', 'reception'], 'delete' => ['admin', 'manager']],
            'appointments' => ['list' => ['admin', 'manager', 'reception', 'professional'], 'show' => ['admin', 'manager', 'reception', 'professional'], 'create' => ['admin', 'manager', 'reception'], 'update' => ['admin', 'manager', 'reception'], 'delete' => ['admin', 'manager']],
            'tabs' => ['list' => ['admin', 'manager', 'reception'], 'show' => ['admin', 'manager', 'reception'], 'create' => ['admin', 'manager', 'reception'], 'update' => ['admin', 'manager', 'reception'], 'delete' => ['admin', 'manager']],
            'tab-items' => ['list' => ['admin', 'manager', 'reception'], 'show' => ['admin', 'manager', 'reception'], 'create' => ['admin', 'manager', 'reception'], 'update' => ['admin', 'manager', 'reception'], 'delete' => ['admin', 'manager']],
            'products' => ['list' => ['admin', 'manager', 'reception'], 'show' => ['admin', 'manager', 'reception'], 'create' => ['admin', 'manager'], 'update' => ['admin', 'manager'], 'delete' => ['admin', 'manager']],
            'services' => ['list' => ['admin', 'manager', 'reception'], 'show' => ['admin', 'manager', 'reception'], 'create' => ['admin', 'manager'], 'update' => ['admin', 'manager'], 'delete' => ['admin', 'manager']],
            'professionals' => ['list' => ['admin', 'manager'], 'show' => ['admin', 'manager'], 'create' => ['admin', 'manager'], 'update' => ['admin', 'manager'], 'delete' => ['admin']],
            'employees' => ['list' => ['admin', 'manager'], 'show' => ['admin', 'manager'], 'create' => ['admin', 'manager'], 'update' => ['admin', 'manager'], 'delete' => ['admin']],
            'suppliers' => ['list' => ['admin', 'manager'], 'show' => ['admin', 'manager'], 'create' => ['admin', 'manager'], 'update' => ['admin', 'manager'], 'delete' => ['admin']],
            'accounts-payable' => ['list' => ['admin', 'manager'], 'show' => ['admin', 'manager'], 'create' => ['admin', 'manager'], 'update' => ['admin', 'manager'], 'delete' => ['admin']],
            'accounts-receivable' => ['list' => ['admin', 'manager', 'reception'], 'show' => ['admin', 'manager', 'reception'], 'create' => ['admin', 'manager', 'reception'], 'update' => ['admin', 'manager', 'reception'], 'delete' => ['admin']],
            'sales' => ['list' => ['admin', 'manager'], 'show' => ['admin', 'manager'], 'create' => ['admin', 'manager'], 'update' => ['admin'], 'delete' => ['admin']],
            'commissions' => ['list' => ['admin', 'manager'], 'show' => ['admin', 'manager'], 'create' => ['admin', 'manager'], 'update' => ['admin', 'manager'], 'delete' => ['admin']],
        ];

        $roles = $matrix[$resource][$action] ?? ['admin'];
        return $this->requireRoles($roles);
    }

    private function repositoryFor(string $resource): CrudRepository
    {
        $resources = $this->resources();
        if (!isset($resources[$resource])) {
            Response::json(['message' => 'Recurso nao suportado.'], 404);
        }

        [$table, $fillable, $searchable] = $resources[$resource];
        return new CrudRepository($table, $fillable, $searchable);
    }

    private function resources(): array
    {
        return [
            'clients' => ['clients', ['name', 'phone', 'cpf', 'email', 'customer_credit', 'notes'], ['name', 'phone', 'cpf']],
            'professionals' => ['professionals', ['name', 'phone', 'document', 'role', 'commission_enabled', 'commission_service_percent', 'commission_product_percent'], ['name', 'role', 'document']],
            'employees' => ['employees', ['name', 'phone', 'cpf', 'role'], ['name', 'role']],
            'suppliers' => ['suppliers', ['company_name', 'phone', 'cnpj', 'email'], ['company_name', 'cnpj']],
            'products' => ['products', ['name', 'sku', 'unit_cost', 'sale_price', 'stock_quantity', 'minimum_stock', 'commission_type', 'commission_value'], ['name', 'sku']],
            'services' => ['services', ['name', 'duration_minutes', 'price', 'commission_type', 'commission_value'], ['name']],
            'appointments' => ['appointments', ['client_id', 'professional_id', 'service_id', 'starts_at', 'ends_at', 'status', 'resource_name', 'notification_channels'], ['status', 'resource_name']],
            'accounts-payable' => ['accounts_payable', ['supplier_id', 'description', 'due_date', 'amount', 'status'], ['description', 'status']],
            'accounts-receivable' => ['accounts_receivable', ['client_id', 'description', 'due_date', 'amount', 'status'], ['description', 'status']],
            'tabs' => ['tabs', ['client_id', 'professional_id', 'status', 'total_amount'], ['status']],
            'tab-items' => ['tab_items', ['tab_id', 'item_type', 'reference_id', 'professional_id', 'description', 'quantity', 'unit_price', 'total_price'], ['description', 'item_type']],
            'sales' => ['sales', ['tab_id', 'client_id', 'subtotal_amount', 'discount_amount', 'paid_amount', 'status', 'paid_at'], ['status']],
            'commissions' => ['commissions', ['sale_id', 'professional_id', 'tab_item_id', 'commission_type', 'base_amount', 'commission_amount', 'status'], ['status']],
        ];
    }

    private function validateResource(string $resource, array $payload, bool $isCreate = true): array
    {
        $required = $isCreate ? ['required'] : [];
        return match ($resource) {
            'clients' => Validator::validate($payload, [
                'name' => $required,
                'phone' => array_merge($required, ['phone']),
                'cpf' => array_merge($required, ['cpf']),
            ]),
            'professionals' => Validator::validate($payload, [
                'name' => $required,
                'phone' => array_merge($required, ['phone']),
                'document' => $required,
                'role' => $required,
            ]),
            'suppliers' => Validator::validate($payload, [
                'company_name' => $required,
                'phone' => array_merge($required, ['phone']),
                'cnpj' => array_merge($required, ['cnpj']),
            ]),
            'employees' => Validator::validate($payload, [
                'name' => $required,
                'phone' => array_merge($required, ['phone']),
                'role' => $required,
            ]),
            'products' => Validator::validate($payload, [
                'name' => $required,
                'sku' => $required,
            ]),
            'services' => Validator::validate($payload, [
                'name' => $required,
            ]),
            'appointments' => Validator::validate($payload, [
                'client_id' => $required,
                'professional_id' => $required,
                'service_id' => $required,
                'starts_at' => $required,
                'ends_at' => $required,
            ]),
            default => [],
        };
    }

    private function reportRows(PDO $pdo, string $reportName): array
    {
        return match ($reportName) {
            'sales' => $pdo->query('SELECT s.id, s.tab_id, c.name AS client, s.subtotal_amount, s.discount_amount, s.paid_amount, s.paid_at FROM sales s INNER JOIN clients c ON c.id = s.client_id ORDER BY s.id DESC')->fetchAll(),
            'stock' => $pdo->query('SELECT id, name, sku, stock_quantity, minimum_stock, sale_price FROM products ORDER BY name ASC')->fetchAll(),
            'finance' => $pdo->query('SELECT ar.id, c.name AS client, ar.description, ar.due_date, ar.amount, ar.status FROM accounts_receivable ar LEFT JOIN clients c ON c.id = ar.client_id ORDER BY ar.id DESC')->fetchAll(),
            default => [],
        };
    }

    private function resolveCatalogItem(PDO $pdo, string $type, int $referenceId): array
    {
        return match ($type) {
            'product' => $this->resolveProduct($pdo, $referenceId),
            'service' => $this->resolveService($pdo, $referenceId),
            default => throw new RuntimeException('Tipo de item nao suportado.'),
        };
    }

    private function resolveProduct(PDO $pdo, int $referenceId): array
    {
        $product = $this->findRow($pdo, 'SELECT * FROM products WHERE id = :id LIMIT 1', ['id' => $referenceId]);
        if ($product === null) {
            throw new RuntimeException('Produto nao encontrado.');
        }

        return [
            'description' => $product['name'],
            'unit_price' => (float) $product['sale_price'],
        ];
    }

    private function resolveService(PDO $pdo, int $referenceId): array
    {
        $service = $this->findRow($pdo, 'SELECT * FROM services WHERE id = :id LIMIT 1', ['id' => $referenceId]);
        if ($service === null) {
            throw new RuntimeException('Servico nao encontrado.');
        }

        return [
            'description' => $service['name'],
            'unit_price' => (float) $service['price'],
        ];
    }

    private function refreshTabTotal(PDO $pdo, int $tabId): void
    {
        $statement = $pdo->prepare('UPDATE tabs SET total_amount = (SELECT COALESCE(SUM(total_price), 0) FROM tab_items WHERE tab_id = :tab_id) WHERE id = :tab_id');
        $statement->execute(['tab_id' => $tabId]);
    }

    private function decreaseProductStock(PDO $pdo, int $productId, float $quantity): void
    {
        $product = $this->findRow($pdo, 'SELECT id, stock_quantity, name FROM products WHERE id = :id LIMIT 1', ['id' => $productId]);
        if ($product === null) {
            throw new RuntimeException('Produto nao encontrado para baixa de estoque.');
        }

        if ((float) $product['stock_quantity'] < $quantity) {
            throw new RuntimeException('Estoque insuficiente para o produto ' . $product['name'] . '.');
        }

        $statement = $pdo->prepare('UPDATE products SET stock_quantity = stock_quantity - :quantity WHERE id = :id');
        $statement->execute(['quantity' => $quantity, 'id' => $productId]);
    }

    private function calculateCommission(PDO $pdo, array $item, int $saleId): ?array
    {
        $professionalId = $item['professional_id'] !== null ? (int) $item['professional_id'] : null;
        if ($professionalId === null) {
            return null;
        }

        $professional = $this->findRow($pdo, 'SELECT * FROM professionals WHERE id = :id LIMIT 1', ['id' => $professionalId]);
        if ($professional === null || (int) $professional['commission_enabled'] !== 1) {
            return null;
        }

        $baseAmount = (float) $item['total_price'];
        $commissionAmount = 0.0;

        if ($item['item_type'] === 'product') {
            $product = $this->findRow($pdo, 'SELECT * FROM products WHERE id = :id LIMIT 1', ['id' => $item['reference_id']]);
            $commissionAmount = $this->resolveCommissionAmount($baseAmount, $product, (float) $professional['commission_product_percent']);
        }

        if ($item['item_type'] === 'service') {
            $service = $this->findRow($pdo, 'SELECT * FROM services WHERE id = :id LIMIT 1', ['id' => $item['reference_id']]);
            $commissionAmount = $this->resolveCommissionAmount($baseAmount, $service, (float) $professional['commission_service_percent']);
        }

        if ($commissionAmount <= 0) {
            return null;
        }

        return [
            'sale_id' => $saleId,
            'professional_id' => $professionalId,
            'tab_item_id' => (int) $item['id'],
            'commission_type' => $item['item_type'],
            'base_amount' => $baseAmount,
            'commission_amount' => round($commissionAmount, 2),
            'status' => 'pending',
        ];
    }

    private function resolveCommissionAmount(float $baseAmount, ?array $catalogRow, float $fallbackPercent): float
    {
        if ($catalogRow === null) {
            return 0;
        }

        $commissionType = $catalogRow['commission_type'] ?? 'none';
        $commissionValue = (float) ($catalogRow['commission_value'] ?? 0);

        return match ($commissionType) {
            'fixed' => $commissionValue,
            'percent' => $baseAmount * ($commissionValue > 0 ? $commissionValue : $fallbackPercent) / 100,
            default => $baseAmount * $fallbackPercent / 100,
        };
    }

    private function getTabDetails(PDO $pdo, int $tabId): array
    {
        $tab = $this->findRow(
            $pdo,
            'SELECT t.*, c.name AS client_name, p.name AS professional_name
            FROM tabs t
            INNER JOIN clients c ON c.id = t.client_id
            LEFT JOIN professionals p ON p.id = t.professional_id
            WHERE t.id = :id LIMIT 1',
            ['id' => $tabId]
        );

        if ($tab === null) {
            throw new RuntimeException('Comanda nao encontrada.');
        }

        $items = $this->findAll($pdo, 'SELECT * FROM tab_items WHERE tab_id = :tab_id ORDER BY id ASC', ['tab_id' => $tabId]);
        $payments = $this->findAll(
            $pdo,
            'SELECT sp.* FROM sale_payments sp INNER JOIN sales s ON s.id = sp.sale_id WHERE s.tab_id = :tab_id ORDER BY sp.id ASC',
            ['tab_id' => $tabId]
        );

        return [
            'tab' => $tab,
            'items' => $items,
            'payments' => $payments,
        ];
    }

    private function findRow(PDO $pdo, string $sql, array $params): ?array
    {
        $statement = $pdo->prepare($sql);
        $statement->execute($params);
        $result = $statement->fetch();

        return $result !== false ? $result : null;
    }

    private function findAll(PDO $pdo, string $sql, array $params): array
    {
        $statement = $pdo->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll();
    }
}
