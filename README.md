# Sistema de Gestao para Salao e Barbearia

Monorepo com backend em PHP 8, web em React + Vite + TypeScript e mobile em React Native com Expo.

## Estrutura

- `backend/`: API REST em PHP com rotas, validacao e schema MySQL.
- `web/`: painel web responsivo com temas e modulos operacionais.
- `mobile/`: app mobile para agenda, clientes, comanda e acompanhamento operacional.
- `docs/`: arquitetura e diretrizes de evolucao.

## Stack adotada

- Backend: PHP 8+, PDO, MySQL
- Frontend web: React 18, TypeScript, Vite
- Mobile: React Native + Expo

## Temas suportados

- Padrao moderno
- Barbearia classica
- Personalizado

## Setup rapido

### Backend

1. Ajuste as credenciais em `backend/src/Config/config.php`.
2. Importe `backend/database/schema.sql` em um banco MySQL.
3. Execute:

```powershell
C:\xampp\php\php.exe -S localhost:8080 -t C:\projetos_salao\backend\public
```

### Web

```powershell
cd C:\projetos_salao\web
npm install
npm run dev
```

### Mobile

```powershell
cd C:\projetos_salao\mobile
npm install
npm run start
```

## Autenticacao inicial

- Usuario: `admin@salaoflow.local`
- Senha: `admin123`
- Usuario: `gerente@salaoflow.local`
- Senha: `admin123`
- Usuario: `recepcao@salaoflow.local`
- Senha: `admin123`

## Perfis

- `admin`: acesso total, incluindo exclusoes, relatorios e comissoes.
- `manager`: acesso gerencial, relatorios, financeiro e cadastros operacionais.
- `reception`: agenda, clientes, comandas, checkout e contas a receber.
- `professional`: leitura de agenda e consulta operacional restrita.

## Endpoints principais

- `POST /api/auth/login`
- `GET /api/auth/me`
- `GET /api/dashboard`
- `GET /api/modules`
- `GET /api/reports`
- `GET /api/reports?report=sales&format=pdf`
- `GET /api/reports?report=stock&format=xlsx`
- `GET /api/audit-logs`
- `GET /api/audit-logs?resource=clients&action=create&user_id=1&date_from=2026-04-01&date_to=2026-04-30`
- `GET /api/tabs/{id}/details`
- `POST /api/tabs/{id}/items`
- `POST /api/tabs/{id}/checkout`
- `POST /api/validate/client`
- `POST /api/validate/professional`
- CRUD generico protegido por token:
- `GET|POST /api/clients`
- `GET|PUT|PATCH|DELETE /api/clients/{id}`
- `GET|POST /api/professionals`
- `GET|POST /api/products`
- `GET|POST /api/services`
- `GET|POST /api/appointments`
- `GET|POST /api/employees`
- `GET|POST /api/suppliers`
- `GET|POST /api/accounts-payable`
- `GET|POST /api/accounts-receivable`
- `GET|POST /api/tabs`

## Observacoes

- Esta entrega agora inclui persistencia MySQL real para os modulos principais via PDO.
- O painel web consome autenticacao e dados do backend real.
- O fluxo operacional de comanda agora executa fechamento transacional com baixa de estoque, pagamentos e comissoes pendentes.
- O checkout com `store_credit` gera contas a receber e atualiza o credito do cliente.
- A API gera arquivos reais em `backend/public/exports` nos formatos `PDF` e `XLSX`.
- O app mobile consome login, dashboard e comanda do backend real.
- A API registra trilha de auditoria em `audit_logs` para login, CRUD, inclusao de itens e checkout.
- O painel web possui consulta de auditoria com filtros por recurso, acao, usuario e periodo.
- O teste integrado do backend cobre health, login, dashboard, CRUD de cliente, inclusao de item em comanda e auditoria filtrada.

## Testes

### Backend

```powershell
cd C:\projetos_salao\backend
npm test
npm run test:integration
```

Observacao: `npm run test:integration` depende de banco MySQL configurado e da API HTTP ativa em `http://localhost:8080`.

### Web

```powershell
cd C:\projetos_salao\web
npm test
```
