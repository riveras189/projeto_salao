import AsyncStorage from '@react-native-async-storage/async-storage'
import React, { useEffect, useState } from 'react'
import { ActivityIndicator, SafeAreaView, ScrollView, StatusBar, StyleSheet, Text, TextInput, TouchableOpacity, View } from 'react-native'
import { addTabItem, checkoutTab, createItem, getDashboard, getList, getTabDetails, login, type DashboardResponse, type ListResponse, type TabResponse } from './api'
import { API_URL, SESSION_TOKEN_KEY } from './config'
import { maskCpf, maskPhone } from './utils'

type TabItemType = 'service' | 'product'

export default function App() {
  const [token, setToken] = useState('')
  const [dashboard, setDashboard] = useState<DashboardResponse | null>(null)
  const [tabDetails, setTabDetails] = useState<TabResponse['data'] | null>(null)
  const [clients, setClients] = useState<Array<Record<string, string | number | null>>>([])
  const [services, setServices] = useState<Array<Record<string, string | number | null>>>([])
  const [products, setProducts] = useState<Array<Record<string, string | number | null>>>([])
  const [form, setForm] = useState({ email: 'admin@salaoflow.local', password: 'admin123' })
  const [clientForm, setClientForm] = useState({ name: '', phone: '', cpf: '' })
  const [tabItemForm, setTabItemForm] = useState<{ item_type: TabItemType; reference_id: string; quantity: string }>({
    item_type: 'service',
    reference_id: '',
    quantity: '1',
  })
  const [loading, setLoading] = useState(false)
  const [restoringSession, setRestoringSession] = useState(true)
  const [message, setMessage] = useState('')

  useEffect(() => {
    AsyncStorage.getItem(SESSION_TOKEN_KEY)
      .then((storedToken) => {
        if (storedToken) {
          setToken(storedToken)
        }
      })
      .finally(() => setRestoringSession(false))
  }, [])

  useEffect(() => {
    if (!token) {
      setDashboard(null)
      setTabDetails(null)
      setClients([])
      setServices([])
      setProducts([])
      return
    }

    setLoading(true)
    Promise.all([
      getDashboard(token),
      getTabDetails(token, 1),
      getList(token, 'clients'),
      getList(token, 'services'),
      getList(token, 'products'),
    ])
      .then(([dashboardResponse, tabResponse, clientsResponse, servicesResponse, productsResponse]) => {
        setDashboard(dashboardResponse)
        setTabDetails(tabResponse.data)
        setClients(clientsResponse.data)
        setServices(servicesResponse.data)
        setProducts(productsResponse.data)
      })
      .catch((error: Error) => setMessage(error.message))
      .finally(() => setLoading(false))
  }, [token])

  useEffect(() => {
    const catalog = tabItemForm.item_type === 'service' ? services : products
    if (catalog.length === 0) return

    const hasCurrent = catalog.some((item) => String(item.id) === tabItemForm.reference_id)
    if (!hasCurrent) {
      setTabItemForm((current) => ({ ...current, reference_id: String(catalog[0].id ?? '') }))
    }
  }, [products, services, tabItemForm.item_type, tabItemForm.reference_id])

  async function handleLogin() {
    try {
      setLoading(true)
      setMessage('')
      const response = await login(form)
      await AsyncStorage.setItem(SESSION_TOKEN_KEY, response.token)
      setToken(response.token)
    } catch (error) {
      setMessage(error instanceof Error ? error.message : 'Falha no login.')
    } finally {
      setLoading(false)
    }
  }

  async function handleLogout() {
    await AsyncStorage.removeItem(SESSION_TOKEN_KEY)
    setToken('')
    setMessage('Sessao encerrada.')
  }

  async function handleClientCreate() {
    try {
      setLoading(true)
      setMessage('')
      await createItem(token, 'clients', clientForm)
      const clientsResponse = await getList(token, 'clients')
      setClients(clientsResponse.data)
      setClientForm({ name: '', phone: '', cpf: '' })
      setMessage('Cliente cadastrado com sucesso.')
    } catch (error) {
      setMessage(error instanceof Error ? error.message : 'Falha ao cadastrar cliente.')
    } finally {
      setLoading(false)
    }
  }

  async function handleAddTabItem() {
    try {
      setLoading(true)
      setMessage('')
      await addTabItem(token, 1, {
        item_type: tabItemForm.item_type,
        reference_id: Number(tabItemForm.reference_id),
        quantity: Number(tabItemForm.quantity),
      })
      const refreshed = await getTabDetails(token, 1)
      setTabDetails(refreshed.data)
      setMessage('Item adicionado na comanda.')
    } catch (error) {
      setMessage(error instanceof Error ? error.message : 'Falha ao adicionar item.')
    } finally {
      setLoading(false)
    }
  }

  async function handleCheckout() {
    if (!tabDetails) return

    try {
      setLoading(true)
      setMessage('')
      await checkoutTab(token, 1, { discount_amount: 0, payments: [{ method: 'pix', amount: Number(tabDetails.tab.total_amount ?? 0) }] })
      const [dashboardResponse, tabResponse] = await Promise.all([
        getDashboard(token),
        getTabDetails(token, 1),
      ])
      setDashboard(dashboardResponse)
      setTabDetails(tabResponse.data)
      setMessage('Comanda finalizada.')
    } catch (error) {
      setMessage(error instanceof Error ? error.message : 'Falha ao finalizar comanda.')
    } finally {
      setLoading(false)
    }
  }

  const catalog = tabItemForm.item_type === 'service' ? services : products

  return (
    <SafeAreaView style={styles.safeArea}>
      <StatusBar barStyle="light-content" />
      <ScrollView contentContainerStyle={styles.container}>
        <Text style={styles.eyebrow}>SalaoFlow Mobile</Text>
        <Text style={styles.title}>Operacao conectada ao backend real</Text>
        <Text style={styles.subtitle}>A URL da API pode ser alterada em `mobile/app.json` no campo `expo.extra.apiUrl`.</Text>

        <View style={styles.panel}>
          <Text style={styles.sectionTitle}>Acesso</Text>
          <Text style={styles.apiHint}>API ativa: {API_URL}</Text>
          <TextInput style={styles.input} placeholder="E-mail" placeholderTextColor="#a2947e" value={form.email} onChangeText={(email) => setForm({ ...form, email })} autoCapitalize="none" />
          <TextInput style={styles.input} placeholder="Senha" placeholderTextColor="#a2947e" secureTextEntry value={form.password} onChangeText={(password) => setForm({ ...form, password })} />
          <TouchableOpacity style={styles.primaryButton} onPress={handleLogin}>
            <Text style={styles.primaryButtonText}>{token ? 'Reautenticar' : 'Entrar'}</Text>
          </TouchableOpacity>
          {token ? (
            <TouchableOpacity style={styles.secondaryButton} onPress={handleLogout}>
              <Text style={styles.secondaryButtonText}>Sair</Text>
            </TouchableOpacity>
          ) : null}
          {message ? <Text style={styles.message}>{message}</Text> : null}
        </View>

        {restoringSession || loading ? <ActivityIndicator color="#c89b3c" /> : null}

        {dashboard ? (
          <>
            <View style={styles.highlight}>
              <Text style={styles.highlightLabel}>Resumo do dia</Text>
              <Text style={styles.highlightValue}>{dashboard.summary.appointments_today ?? 0} atendimentos</Text>
              <Text style={styles.highlightSmall}>Comandas abertas: {dashboard.summary.open_tabs ?? 0}</Text>
            </View>

            <View style={styles.grid}>
              {[
                ['Clientes', String(dashboard.summary.clients ?? 0)],
                ['Profissionais', String(dashboard.summary.professionals ?? 0)],
                ['Produtos', String(dashboard.summary.products ?? 0)],
                ['Receber', `R$ ${Number(dashboard.summary.receivable_total ?? 0).toFixed(2)}`],
              ].map(([title, value]) => (
                <View key={title} style={styles.card}>
                  <Text style={styles.cardTitle}>{title}</Text>
                  <Text style={styles.cardValue}>{value}</Text>
                </View>
              ))}
            </View>

            <View style={styles.panel}>
              <Text style={styles.sectionTitle}>Agenda imediata</Text>
              {dashboard.appointments.map((item) => (
                <View key={`${item.starts_at}-${item.client}`} style={styles.row}>
                  <Text style={styles.rowHour}>{item.starts_at.slice(11, 16)}</Text>
                  <View style={styles.rowContent}>
                    <Text style={styles.rowTitle}>{item.client}</Text>
                    <Text style={styles.rowSubtitle}>{item.service} com {item.professional}</Text>
                  </View>
                </View>
              ))}
            </View>

            <View style={styles.panel}>
              <Text style={styles.sectionTitle}>Clientes recentes</Text>
              <TextInput style={styles.input} placeholder="Nome do cliente" placeholderTextColor="#a2947e" value={clientForm.name} onChangeText={(name) => setClientForm({ ...clientForm, name })} />
              <TextInput style={styles.input} placeholder="(11) 99999-9999" placeholderTextColor="#a2947e" value={clientForm.phone} onChangeText={(phone) => setClientForm({ ...clientForm, phone: maskPhone(phone) })} keyboardType="phone-pad" />
              <TextInput style={styles.input} placeholder="000.000.000-00" placeholderTextColor="#a2947e" value={clientForm.cpf} onChangeText={(cpf) => setClientForm({ ...clientForm, cpf: maskCpf(cpf) })} keyboardType="number-pad" />
              <TouchableOpacity style={styles.secondaryButton} onPress={handleClientCreate}>
                <Text style={styles.secondaryButtonText}>Cadastrar cliente</Text>
              </TouchableOpacity>
              {clients.slice(0, 5).map((client) => (
                <View key={String(client.id)} style={styles.row}>
                  <View style={styles.rowContent}>
                    <Text style={styles.rowTitle}>{String(client.name ?? '')}</Text>
                    <Text style={styles.rowSubtitle}>{String(client.phone ?? '')}</Text>
                  </View>
                  <Text style={styles.rowHour}>{String(client.cpf ?? '')}</Text>
                </View>
              ))}
            </View>

            <View style={styles.panel}>
              <Text style={styles.sectionTitle}>Comanda #1</Text>
              <Text style={styles.rowSubtitle}>Status: {String(tabDetails?.tab.status ?? '')}</Text>
              <Text style={styles.rowSubtitle}>Total: R$ {Number(tabDetails?.tab.total_amount ?? 0).toFixed(2)}</Text>
              <View style={styles.segmentedControl}>
                {(['service', 'product'] as TabItemType[]).map((type) => (
                  <TouchableOpacity
                    key={type}
                    style={[styles.segmentButton, tabItemForm.item_type === type ? styles.segmentButtonActive : undefined]}
                    onPress={() => setTabItemForm((current) => ({ ...current, item_type: type, reference_id: '' }))}
                  >
                    <Text style={tabItemForm.item_type === type ? styles.segmentButtonTextActive : styles.segmentButtonText}>
                      {type === 'service' ? 'Servico' : 'Produto'}
                    </Text>
                  </TouchableOpacity>
                ))}
              </View>
              <View style={styles.catalogList}>
                {catalog.map((item) => {
                  const selected = String(item.id) === tabItemForm.reference_id
                  return (
                    <TouchableOpacity
                      key={String(item.id)}
                      style={[styles.catalogOption, selected ? styles.catalogOptionActive : undefined]}
                      onPress={() => setTabItemForm((current) => ({ ...current, reference_id: String(item.id ?? '') }))}
                    >
                      <Text style={selected ? styles.catalogOptionTitleActive : styles.catalogOptionTitle}>{String(item.name ?? item.description ?? '')}</Text>
                      <Text style={styles.catalogOptionSubtitle}>
                        {tabItemForm.item_type === 'service' ? `R$ ${Number(item.price ?? 0).toFixed(2)}` : `SKU ${String(item.sku ?? '')}`}
                      </Text>
                    </TouchableOpacity>
                  )
                })}
              </View>
              <TextInput style={styles.input} placeholder="Quantidade" placeholderTextColor="#a2947e" value={tabItemForm.quantity} onChangeText={(quantity) => setTabItemForm({ ...tabItemForm, quantity })} keyboardType="number-pad" />
              {tabDetails?.items.map((item) => (
                <View key={String(item.id)} style={styles.row}>
                  <View style={styles.rowContent}>
                    <Text style={styles.rowTitle}>{String(item.description ?? '')}</Text>
                    <Text style={styles.rowSubtitle}>Qtd {String(item.quantity ?? '')}</Text>
                  </View>
                  <Text style={styles.rowHour}>R$ {Number(item.total_price ?? 0).toFixed(2)}</Text>
                </View>
              ))}
              <TouchableOpacity style={styles.primaryButton} onPress={handleAddTabItem}>
                <Text style={styles.primaryButtonText}>Adicionar item</Text>
              </TouchableOpacity>
              <TouchableOpacity style={styles.secondaryButton} onPress={handleCheckout}>
                <Text style={styles.secondaryButtonText}>Finalizar com PIX</Text>
              </TouchableOpacity>
            </View>
          </>
        ) : null}
      </ScrollView>
    </SafeAreaView>
  )
}

const styles = StyleSheet.create({
  safeArea: { flex: 1, backgroundColor: '#120f0b' },
  container: { padding: 20, gap: 16 },
  eyebrow: { color: '#c89b3c', textTransform: 'uppercase', letterSpacing: 2, fontSize: 12 },
  title: { color: '#fff7ea', fontSize: 28, fontWeight: '700' },
  subtitle: { color: '#d2c6b0', fontSize: 15, lineHeight: 22 },
  apiHint: { color: '#a2947e', fontSize: 12 },
  highlight: { backgroundColor: '#c89b3c', borderRadius: 20, padding: 16, gap: 6 },
  highlightLabel: { color: '#33250c', fontSize: 12, textTransform: 'uppercase' },
  highlightValue: { color: '#201507', fontSize: 24, fontWeight: '700' },
  highlightSmall: { color: '#33250c' },
  grid: { gap: 12 },
  card: { backgroundColor: '#1c1712', borderRadius: 18, padding: 16 },
  cardTitle: { color: '#fff7ea', fontSize: 16, fontWeight: '600' },
  cardValue: { color: '#d2c6b0', marginTop: 6 },
  panel: { backgroundColor: '#17120d', borderRadius: 20, padding: 18, gap: 10 },
  sectionTitle: { color: '#fff7ea', fontSize: 18, fontWeight: '700' },
  input: { backgroundColor: '#221b15', color: '#fff7ea', borderRadius: 14, padding: 14 },
  primaryButton: { backgroundColor: '#c89b3c', borderRadius: 14, padding: 14, alignItems: 'center' },
  primaryButtonText: { color: '#201507', fontWeight: '700' },
  secondaryButton: { backgroundColor: '#2a241d', borderRadius: 14, padding: 14, alignItems: 'center' },
  secondaryButtonText: { color: '#f3e6cd', fontWeight: '700' },
  segmentedControl: { flexDirection: 'row', gap: 10 },
  segmentButton: { flex: 1, backgroundColor: '#221b15', borderRadius: 14, padding: 12, alignItems: 'center' },
  segmentButtonActive: { backgroundColor: '#c89b3c' },
  segmentButtonText: { color: '#d2c6b0', fontWeight: '600' },
  segmentButtonTextActive: { color: '#201507', fontWeight: '700' },
  catalogList: { gap: 10 },
  catalogOption: { backgroundColor: '#221b15', borderRadius: 14, padding: 14, gap: 4 },
  catalogOptionActive: { borderWidth: 1, borderColor: '#c89b3c' },
  catalogOptionTitle: { color: '#fff7ea', fontWeight: '600' },
  catalogOptionTitleActive: { color: '#c89b3c', fontWeight: '700' },
  catalogOptionSubtitle: { color: '#a2947e' },
  message: { color: '#d2c6b0' },
  row: { flexDirection: 'row', justifyContent: 'space-between', gap: 12, backgroundColor: '#221b15', borderRadius: 14, padding: 14, alignItems: 'center' },
  rowHour: { color: '#f3e6cd', fontWeight: '700' },
  rowContent: { flex: 1 },
  rowTitle: { color: '#fff7ea', fontWeight: '600' },
  rowSubtitle: { color: '#d2c6b0' },
})
