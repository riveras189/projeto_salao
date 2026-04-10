import { useEffect, useState } from 'react'
import { API_URL, addTabItem, checkoutTab, createItem, exportReport, getAuditLogs, getDashboard, getList, getTabDetails, login } from './api'
import { maskCpf, maskPhone } from './utils'

type ThemeKey = 'default' | 'classic-barbershop' | 'custom'

const themes: Record<ThemeKey, { name: string; className: string; accent: string }> = {
  default: { name: 'Padrao', className: 'theme-default', accent: '#8b5cf6' },
  'classic-barbershop': { name: 'Barbearia Classica', className: 'theme-classic', accent: '#c89b3c' },
  custom: { name: 'Customizado', className: 'theme-custom', accent: '#14b8a6' },
}

const modules = [
  { name: 'Clientes', description: 'CRUD validado com telefone, CPF, credito e historico.' },
  { name: 'Profissionais', description: 'Documento, papel, agenda e regras de comissao.' },
  { name: 'Produtos', description: 'Estoque minimo, custo, venda e comissao sobre venda.' },
  { name: 'Servicos', description: 'Duracao, valor e politica de comissao por execucao.' },
  { name: 'Agendamento', description: 'Reserva por horario, recurso e profissional.' },
  { name: 'Financeiro', description: 'Caixa, contas a pagar, receber e fiado.' },
]

const reportRows = [
  { report: 'Vendas por periodo', format: 'PDF / XLSX', owner: 'Financeiro' },
  { report: 'Estoque e giro', format: 'PDF / XLSX', owner: 'Operacoes' },
  { report: 'Desempenho dos profissionais', format: 'PDF / XLSX', owner: 'Gestao' },
]

export default function App() {
  const [theme, setTheme] = useState<ThemeKey>('default')
  const [token, setToken] = useState('')
  const [authForm, setAuthForm] = useState({ email: 'admin@salaoflow.local', password: 'admin123' })
  const [clientForm, setClientForm] = useState({ name: '', phone: '', cpf: '' })
  const [dashboard, setDashboard] = useState<Record<string, number>>({})
  const [appointments, setAppointments] = useState<Array<{ starts_at: string; client: string; service: string; professional: string }>>([])
  const [clients, setClients] = useState<Array<Record<string, string | number | null>>>([])
  const [products, setProducts] = useState<Array<Record<string, string | number | null>>>([])
  const [services, setServices] = useState<Array<Record<string, string | number | null>>>([])
  const [search, setSearch] = useState({ clients: '', products: '', services: '' })
  const [debouncedSearch, setDebouncedSearch] = useState(search)
  const [tabDetails, setTabDetails] = useState<{ tab: Record<string, string | number | null>; items: Array<Record<string, string | number | null>>; payments: Array<Record<string, string | number | null>> } | null>(null)
  const [tabItemForm, setTabItemForm] = useState({ item_type: 'service', reference_id: '1', quantity: '1' })
  const [auditFilters, setAuditFilters] = useState({ resource: '', action: '', user_id: '', date_from: '', date_to: '' })
  const [auditLogs, setAuditLogs] = useState<Array<Record<string, string | number | null>>>([])
  const [error, setError] = useState('')
  const [success, setSuccess] = useState('')

  useEffect(() => {
    const timeoutId = window.setTimeout(() => setDebouncedSearch(search), 300)
    return () => window.clearTimeout(timeoutId)
  }, [search])

  useEffect(() => {
    if (!token) return

    Promise.all([getDashboard(token), getList(token, 'clients', debouncedSearch.clients), getList(token, 'products', debouncedSearch.products), getList(token, 'services', debouncedSearch.services), getTabDetails(token, 1), getAuditLogs(token, {})])
      .then(([dashboardResponse, clientsResponse, productsResponse, servicesResponse, tabResponse, auditResponse]) => {
        setDashboard(dashboardResponse.summary)
        setAppointments(dashboardResponse.appointments)
        setClients(clientsResponse.data)
        setProducts(productsResponse.data)
        setServices(servicesResponse.data)
        setTabDetails(tabResponse.data)
        setAuditLogs(auditResponse.data)
      })
      .catch((requestError: Error) => setError(requestError.message))
  }, [token, debouncedSearch.clients, debouncedSearch.products, debouncedSearch.services])

  async function handleLogin() {
    try {
      setError('')
      setSuccess('')
      const response = await login(authForm.email, authForm.password)
      setToken(response.token)
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Falha ao autenticar.')
    }
  }

  async function handleClientSubmit() {
    try {
      setError('')
      setSuccess('Cliente salvo com sucesso.')
      await createItem(token, 'clients', clientForm)
      const refreshed = await getList(token, 'clients')
      setClients(refreshed.data)
      setClientForm({ name: '', phone: '', cpf: '' })
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Falha ao salvar cliente.')
    }
  }

  async function handleAddTabItem() {
    try {
      setError('')
      setSuccess('')
      await addTabItem(token, 1, {
        item_type: tabItemForm.item_type,
        reference_id: Number(tabItemForm.reference_id),
        quantity: Number(tabItemForm.quantity),
      })
      const refreshed = await getTabDetails(token, 1)
      setTabDetails(refreshed.data)
      setSuccess('Item adicionado na comanda.')
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Falha ao adicionar item.')
    }
  }

  async function handleCheckout() {
    if (!tabDetails) return

    try {
      setError('')
      setSuccess('')
      await checkoutTab(token, 1, {
        discount_amount: 0,
        payments: [{ method: 'pix', amount: Number(tabDetails.tab.total_amount ?? 0) }],
      })
      const refreshedDashboard = await getDashboard(token)
      const refreshedTab = await getTabDetails(token, 1)
      const refreshedProducts = await getList(token, 'products')
      setDashboard(refreshedDashboard.summary)
      setTabDetails(refreshedTab.data)
      setProducts(refreshedProducts.data)
      setSuccess('Comanda finalizada com sucesso.')
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Falha ao finalizar comanda.')
    }
  }

  async function handleExport(report: 'sales' | 'stock' | 'finance', format: 'pdf' | 'xlsx') {
    try {
      setError('')
      setSuccess('')
      const response = await exportReport(token, report, format)
      window.open(`http://localhost:8080${response.export.url}`, '_blank')
      setSuccess(`Exportacao ${format.toUpperCase()} gerada para ${report}.`)
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Falha ao exportar relatorio.')
    }
  }

  async function handleAuditSearch() {
    try {
      setError('')
      const response = await getAuditLogs(token, auditFilters)
      setAuditLogs(response.data)
      setSuccess('Auditoria atualizada.')
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Falha ao consultar auditoria.')
    }
  }

  const stats = [
    { title: 'Clientes', value: String(dashboard.clients ?? 0), detail: 'Base ativa de relacionamento' },
    { title: 'Profissionais', value: String(dashboard.professionals ?? 0), detail: 'Equipe com comissao e agenda' },
    { title: 'Produtos', value: String(dashboard.products ?? 0), detail: 'Catalogo e estoque monitorados' },
    { title: 'Agenda hoje', value: String(dashboard.appointments_today ?? 0), detail: 'Atendimentos planejados' },
  ]

  return (
    <div className={`app-shell ${themes[theme].className}`}>
      <aside className="sidebar">
        <div>
          <p className="eyebrow">SalaoFlow</p>
          <h1>Gestao integrada para salao e barbearia</h1>
          <p className="muted">Operacao, agenda, estoque, financeiro e relatorios em uma experiencia unica.</p>
        </div>

        <div className="theme-switcher">
          {Object.entries(themes).map(([key, value]) => (
            <button
              key={key}
              className={theme === key ? 'active' : ''}
              onClick={() => setTheme(key as ThemeKey)}
              style={{ borderColor: value.accent }}
            >
              {value.name}
            </button>
          ))}
        </div>

        <div className="panel emphasis">
          <h3>Personalizacao completa</h3>
          <p>A plataforma permite trocar paleta, tipografia, logo, imagens e densidade visual da operacao.</p>
        </div>
      </aside>

      <main className="content">
        <section className="panel login-bar">
          <div>
            <p className="eyebrow">API</p>
            <h3>{token ? `Conectado em ${API_URL}` : 'Entre para usar o backend real'}</h3>
          </div>
          <div className="login-grid">
            <input placeholder="E-mail" value={authForm.email} onChange={(event) => setAuthForm({ ...authForm, email: event.target.value })} />
            <input placeholder="Senha" type="password" value={authForm.password} onChange={(event) => setAuthForm({ ...authForm, password: event.target.value })} />
            <button className="primary" onClick={handleLogin}>Entrar</button>
          </div>
          {error ? <small className="error-text">{error}</small> : null}
          {success ? <small className="success-text">{success}</small> : null}
        </section>

        <section className="hero panel">
          <div>
            <p className="eyebrow">Visao executiva</p>
            <h2>Uma unica tela para o dia a dia da recepcao, profissionais e gerencia.</h2>
          </div>
          <div className="hero-badge">Tema ativo: {themes[theme].name}</div>
        </section>

        <section className="grid cards-grid">
          {stats.map((card) => (
            <article key={card.title} className="panel stat-card">
              <span>{card.title}</span>
              <strong>{card.value}</strong>
              <small>{card.detail}</small>
            </article>
          ))}
        </section>

        <section className="grid two-columns">
          <div className="panel">
            <div className="section-title">
              <h3>Agendador avancado</h3>
              <span>Disponibilidade, duracao, recurso e notificacao</span>
            </div>
            <div className="schedule-list">
              {appointments.map((item) => (
                <div key={`${item.starts_at}-${item.client}`} className="schedule-row">
                  <strong>{item.starts_at.slice(11, 16)}</strong>
                  <div>
                    <div>{item.client}</div>
                    <small>{item.service} com {item.professional}</small>
                  </div>
                  <span>Agendado</span>
                </div>
              ))}
            </div>
          </div>

          <div className="panel">
            <div className="section-title">
              <h3>Cadastro com validacao</h3>
              <span>Clientes com mascara para telefone e CPF</span>
            </div>
            <div className="form-grid">
              <input placeholder="Nome do cliente" value={clientForm.name} onChange={(event) => setClientForm({ ...clientForm, name: event.target.value })} />
              <input placeholder="(11) 99999-9999" value={clientForm.phone} onChange={(event) => setClientForm({ ...clientForm, phone: maskPhone(event.target.value) })} />
              <input placeholder="000.000.000-00" value={clientForm.cpf} onChange={(event) => setClientForm({ ...clientForm, cpf: maskCpf(event.target.value) })} />
              <button className="primary" onClick={handleClientSubmit} disabled={!token}>Salvar cliente</button>
            </div>
          </div>
        </section>

        <section className="panel">
          <div className="section-title">
            <h3>Modulos centrais</h3>
            <span>Arquitetura pensada para operacao completa</span>
          </div>
          <div className="module-grid">
            {modules.map((module) => (
              <article key={module.name} className="module-card">
                <h4>{module.name}</h4>
                <p>{module.description}</p>
              </article>
            ))}
          </div>
        </section>

        <section className="grid two-columns">
          <div className="panel">
            <div className="section-title">
              <h3>Clientes cadastrados</h3>
              <span>Persistencia real no MySQL</span>
            </div>
            <input placeholder="Buscar cliente por nome, telefone ou CPF" value={search.clients} onChange={(event) => setSearch({ ...search, clients: event.target.value })} />
            <table>
              <thead>
                <tr>
                  <th>Nome</th>
                  <th>Telefone</th>
                  <th>CPF</th>
                </tr>
              </thead>
              <tbody>
                {clients.slice(0, 5).map((row) => (
                  <tr key={String(row.id)}>
                    <td>{String(row.name ?? '')}</td>
                    <td>{String(row.phone ?? '')}</td>
                    <td>{String(row.cpf ?? '')}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          <div className="panel">
            <div className="section-title">
              <h3>Produtos em catalogo</h3>
              <span>Base pronta para estoque e baixa automatica</span>
            </div>
            <input placeholder="Buscar produto por nome ou SKU" value={search.products} onChange={(event) => setSearch({ ...search, products: event.target.value })} />
            <table>
              <thead>
                <tr>
                  <th>Produto</th>
                  <th>SKU</th>
                  <th>Preco</th>
                </tr>
              </thead>
              <tbody>
                {products.slice(0, 5).map((row) => (
                  <tr key={String(row.id)}>
                    <td>{String(row.name ?? '')}</td>
                    <td>{String(row.sku ?? '')}</td>
                    <td>{String(row.sale_price ?? '')}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </section>

        <section className="grid two-columns">
          <div className="panel">
            <div className="section-title">
              <h3>Comanda e PDV</h3>
              <span>Venda unificada de servicos e produtos</span>
            </div>
            <input placeholder="Buscar item do catalogo" value={search[tabItemForm.item_type === 'service' ? 'services' : 'products']} onChange={(event) => setSearch({ ...search, [tabItemForm.item_type === 'service' ? 'services' : 'products']: event.target.value })} />
            <div className="form-grid">
              <select value={tabItemForm.item_type} onChange={(event) => setTabItemForm({ ...tabItemForm, item_type: event.target.value, reference_id: '1' })}>
                <option value="service">Servico</option>
                <option value="product">Produto</option>
              </select>
              <select value={tabItemForm.reference_id} onChange={(event) => setTabItemForm({ ...tabItemForm, reference_id: event.target.value })}>
                {(tabItemForm.item_type === 'service' ? services : products).map((row) => (
                  <option key={String(row.id)} value={String(row.id)}>
                    {String(row.name ?? row.description ?? '')}
                  </option>
                ))}
              </select>
              <input value={tabItemForm.quantity} onChange={(event) => setTabItemForm({ ...tabItemForm, quantity: event.target.value })} placeholder="Quantidade" />
              <button className="primary" onClick={handleAddTabItem} disabled={!token}>Adicionar item</button>
              <button className="primary secondary" onClick={handleCheckout} disabled={!token || !tabDetails || String(tabDetails.tab.status) !== 'open'}>Finalizar comanda</button>
            </div>
            <ul className="simple-list">
              <li>Multiplos pagamentos: PIX, debito, credito, dinheiro e fiado</li>
              <li>Baixa automatica no estoque ao fechar a venda</li>
              <li>Calculo de comissao direto na finalizacao</li>
            </ul>
          </div>

          <div className="panel">
            <div className="section-title">
              <h3>Comanda aberta #1</h3>
              <span>Total atual: R$ {Number(tabDetails?.tab.total_amount ?? 0).toFixed(2)}</span>
            </div>
            <table>
              <thead>
                <tr>
                  <th>Item</th>
                  <th>Qtd</th>
                  <th>Total</th>
                </tr>
              </thead>
              <tbody>
                {tabDetails?.items.map((row) => (
                  <tr key={String(row.id)}>
                    <td>{String(row.description ?? '')}</td>
                    <td>{String(row.quantity ?? '')}</td>
                    <td>R$ {Number(row.total_price ?? 0).toFixed(2)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </section>

        <section className="panel">
          <div className="section-title">
            <h3>Relatorios e exportacao</h3>
            <span>Indicadores gerenciais para todos os modulos</span>
          </div>
          <div className="report-actions">
            <button className="primary" onClick={() => handleExport('sales', 'pdf')} disabled={!token}>Vendas PDF</button>
            <button className="primary secondary" onClick={() => handleExport('sales', 'xlsx')} disabled={!token}>Vendas XLSX</button>
            <button className="primary" onClick={() => handleExport('stock', 'pdf')} disabled={!token}>Estoque PDF</button>
            <button className="primary secondary" onClick={() => handleExport('finance', 'xlsx')} disabled={!token}>Financeiro XLSX</button>
          </div>
          <table>
            <thead>
              <tr>
                <th>Relatorio</th>
                <th>Formato</th>
                <th>Area</th>
              </tr>
            </thead>
            <tbody>
              {reportRows.map((row) => (
                <tr key={row.report}>
                  <td>{row.report}</td>
                  <td>{row.format}</td>
                  <td>{row.owner}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>

        <section className="panel">
          <div className="section-title">
            <h3>Auditoria operacional</h3>
            <span>Filtros por recurso, acao, usuario e periodo</span>
          </div>
          <div className="audit-filters">
            <input placeholder="Recurso" value={auditFilters.resource} onChange={(event) => setAuditFilters({ ...auditFilters, resource: event.target.value })} />
            <input placeholder="Acao" value={auditFilters.action} onChange={(event) => setAuditFilters({ ...auditFilters, action: event.target.value })} />
            <input placeholder="Usuario ID" value={auditFilters.user_id} onChange={(event) => setAuditFilters({ ...auditFilters, user_id: event.target.value })} />
            <input type="date" value={auditFilters.date_from} onChange={(event) => setAuditFilters({ ...auditFilters, date_from: event.target.value })} />
            <input type="date" value={auditFilters.date_to} onChange={(event) => setAuditFilters({ ...auditFilters, date_to: event.target.value })} />
            <button className="primary" onClick={handleAuditSearch} disabled={!token}>Buscar auditoria</button>
          </div>
          <table>
            <thead>
              <tr>
                <th>ID</th>
                <th>Usuario</th>
                <th>Acao</th>
                <th>Recurso</th>
                <th>Data</th>
              </tr>
            </thead>
            <tbody>
              {auditLogs.slice(0, 10).map((row) => (
                <tr key={String(row.id)}>
                  <td>{String(row.id ?? '')}</td>
                  <td>{String(row.user_name ?? '')}</td>
                  <td>{String(row.action ?? '')}</td>
                  <td>{String(row.resource ?? '')}</td>
                  <td>{String(row.created_at ?? '')}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>
      </main>
    </div>
  )
}
