# Arquitetura proposta

## Camadas

- `backend`: API HTTP orientada a modulos de negocio.
- `web`: cockpit operacional para recepcao, gerencia e financeiro.
- `mobile`: operacao agil para atendimento, agenda e fechamento.

## Modulos funcionais

1. Cadastros: clientes, profissionais, funcionarios e fornecedores.
2. Catalogo e estoque: produtos, servicos, inventario e compras.
3. Agenda e atendimento: disponibilidade, recursos, notificacoes e comanda.
4. Financeiro: caixa/PDV, contas a pagar, contas a receber e fiado.
5. Relatorios: exportacao PDF/XLSX por modulo.

## Regras centrais

- Telefone, CPF e CNPJ possuem validacao no backend e mascara no frontend.
- Produtos e servicos suportam regra de comissao propria.
- A comanda consolida itens consumidos e fecha no PDV.
- O estoque deve ser baixado automaticamente por vendas de produtos.
- Agendamentos precisam respeitar duracao, profissional e recurso reservado.

## Estado atual

1. Persistencia principal implementada com `PDO` e CRUD generico por recurso.
2. Autenticacao inicial implementada com token assinado via HMAC.
3. Painel web conectado ao backend para login, dashboard, clientes, produtos e comanda.
4. Checkout da comanda com baixa automatica de estoque, registro de pagamentos e comissoes pendentes.
5. Exportacao real de relatorios em `PDF` e `XLSX` via geracao server-side.
6. App mobile conectado ao backend para login, agenda e comanda.
7. Auditoria de acoes sensiveis persistida em banco para rastreabilidade operacional.
8. Painel web com consulta operacional de auditoria para acompanhamento gerencial.

## Proximos incrementos recomendados

1. Conectar notificacoes por e-mail e SMS.
2. Evoluir exportacao para layouts empresariais com bibliotecas especializadas.
3. Adicionar testes automatizados de API, web e mobile com cenarios integrados de banco.
4. Expandir o mobile com agenda completa, clientes e recebimentos.
5. Adicionar filtros e consultas avancadas para auditoria.
