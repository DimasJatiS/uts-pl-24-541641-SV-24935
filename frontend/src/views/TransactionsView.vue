<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { holdingsApi, portfolioApi, transactionsApi } from '../api'
import { firstError, parseApiError } from '../utils/errors'
import { formatAmount, formatPrice, formatUsd } from '../utils/format'

const props = defineProps({
  id: { type: String, required: true },
})

const holding = ref(null)
const transactions = ref([])
const currentPrice = ref(null)
const form = reactive({ type: 'buy', amount: '', price_usd: '' })
const loading = ref(true)
const submitting = ref(false)
const notice = ref('')
const error = ref({ message: '', fields: {} })

// Orang Indonesia sering menulis desimal dengan koma: "0,5" → "0.5".
const normalizeNumber = (value) => String(value).trim().replace(',', '.')

const dateFormat = new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' })

// Harga ≥ $1 cukup 2 desimal; koin murah (mis. SHIB) tetap butuh presisi penuh.
const formatQuote = (value) => (Number(value) >= 1 ? formatUsd(value) : formatPrice(value))

const symbol = computed(() => holding.value?.coin?.symbol ?? '')
const isSell = computed(() => form.type === 'sell')
const hasFieldErrors = computed(() => Object.keys(error.value.fields).length > 0)

// Hanya untuk pratinjau tampilan; angka yang disimpan dihitung server dengan BigDecimal.
const previewTotal = computed(() => {
  const amount = Number(normalizeNumber(form.amount))
  const price = Number(normalizeNumber(form.price_usd))
  return amount > 0 && price >= 0 && form.price_usd !== '' ? amount * price : null
})

onMounted(async () => {
  try {
    const [h, list] = await Promise.all([holdingsApi.get(props.id), transactionsApi.list(props.id)])
    holding.value = h
    transactions.value = list
  } catch (e) {
    error.value = parseApiError(e)
  } finally {
    loading.value = false
  }

  // Harga terisi otomatis dari CoinGecko; gagal mengambil harga tidak menghalangi form.
  try {
    const summary = await portfolioApi.summary()
    const row = summary.holdings.find((r) => String(r.holding_id) === String(props.id))
    if (row?.price_usd) {
      currentPrice.value = row.price_usd
      // CoinGecko bisa memberi > 8 desimal, sedangkan API menerima maksimal 8.
      if (!form.price_usd) form.price_usd = Number(row.price_usd).toFixed(8).replace(/\.?0+$/, '')
    }
  } catch {
    // biarkan kosong, user mengisi sendiri
  }
})

function sellAll() {
  form.type = 'sell'
  form.amount = holding.value.amount
}

async function submit() {
  submitting.value = true
  notice.value = ''
  error.value = { message: '', fields: {} }

  try {
    const result = await transactionsApi.create(props.id, {
      type: form.type,
      amount: normalizeNumber(form.amount),
      price_usd: normalizeNumber(form.price_usd),
    })
    holding.value = result.holding
    transactions.value = [result.transaction, ...transactions.value]
    form.amount = ''
    notice.value = `${result.transaction.type === 'buy' ? 'Pembelian' : 'Penjualan'} ${formatAmount(result.transaction.amount)} ${symbol.value} dicatat.`
  } catch (e) {
    error.value = parseApiError(e)
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <section class="tx-page">
    <RouterLink class="back-link" :to="{ name: 'dashboard' }">← Kembali ke portofolio</RouterLink>

    <div v-if="loading" class="skeleton" aria-busy="true">Memuat…</div>

    <p v-else-if="!holding" class="alert alert-error" role="alert">{{ error.message }}</p>

    <template v-else>
      <header class="tx-head">
        <p class="eyebrow">{{ holding.coin?.name }}</p>
        <h1>Transaksi {{ symbol }}</h1>
      </header>

      <div class="stats tx-stats">
        <div class="stat">
          <p class="stat-label">Saldo</p>
          <p class="stat-value num">{{ formatAmount(holding.amount) }} <span class="unit">{{ symbol }}</span></p>
        </div>
        <div class="stat">
          <p class="stat-label">Harga beli rata-rata</p>
          <p class="stat-value num">{{ formatQuote(holding.avg_buy_price_usd) }}</p>
        </div>
        <div class="stat">
          <p class="stat-label">Harga sekarang</p>
          <p class="stat-value num">{{ currentPrice ? formatQuote(currentPrice) : '—' }}</p>
        </div>
      </div>

      <div class="tx-layout">
        <form class="card tx-form" novalidate @submit.prevent="submit">
          <h2>Catat transaksi</h2>

          <fieldset class="segmented">
            <legend class="sr-only">Jenis transaksi</legend>
            <label :class="{ active: !isSell }">
              <input v-model="form.type" type="radio" name="type" value="buy" />
              <span>Beli</span>
            </label>
            <label :class="{ active: isSell, sell: true }">
              <input v-model="form.type" type="radio" name="type" value="sell" />
              <span>Jual</span>
            </label>
          </fieldset>
          <small v-if="firstError(error.fields, 'type')" class="field-error">{{ firstError(error.fields, 'type') }}</small>

          <label class="field">
            <span class="field-row">
              Jumlah koin
              <button v-if="isSell && Number(holding.amount) > 0" class="link-btn" type="button" @click="sellAll">
                Jual semua ({{ formatAmount(holding.amount) }})
              </button>
            </span>
            <input
              v-model="form.amount"
              type="text"
              inputmode="decimal"
              autocomplete="off"
              placeholder="contoh: 0.1"
              :aria-invalid="Boolean(firstError(error.fields, 'amount'))"
              required
            />
            <small v-if="firstError(error.fields, 'amount')" class="field-error" role="alert">{{ firstError(error.fields, 'amount') }}</small>
          </label>

          <label class="field">
            <span>Harga per koin (USD)</span>
            <input
              v-model="form.price_usd"
              type="text"
              inputmode="decimal"
              autocomplete="off"
              placeholder="contoh: 70000"
              :aria-invalid="Boolean(firstError(error.fields, 'price_usd'))"
              required
            />
            <small v-if="currentPrice" class="hint">Terisi harga CoinGecko saat ini, boleh diubah.</small>
            <small v-if="firstError(error.fields, 'price_usd')" class="field-error" role="alert">{{ firstError(error.fields, 'price_usd') }}</small>
          </label>

          <p class="preview" aria-live="polite">
            <span>Total</span>
            <strong class="num">{{ previewTotal === null ? '—' : formatUsd(previewTotal) }}</strong>
          </p>

          <p v-if="error.message && !hasFieldErrors" class="alert alert-error" role="alert">{{ error.message }}</p>
          <p v-if="notice" class="alert alert-success" role="status">{{ notice }}</p>

          <button class="btn btn-primary btn-block" :class="{ 'btn-sell': isSell }" type="submit" :disabled="submitting">
            {{ submitting ? 'Menyimpan…' : isSell ? 'Catat jual' : 'Catat beli' }}
          </button>

          <p class="formula">
            Untung/rugi = (harga sekarang − harga beli rata-rata) × jumlah koin. Membeli lagi mengubah harga rata-rata; menjual tidak.
          </p>
        </form>

        <section class="tx-history" aria-labelledby="riwayat-title">
          <h2 id="riwayat-title">Riwayat <span class="count">{{ transactions.length }}</span></h2>

          <p v-if="transactions.length === 0" class="empty">Belum ada transaksi.</p>

          <div v-else class="table-wrap">
            <table class="table history-table">
              <thead>
                <tr>
                  <th scope="col">Tanggal</th>
                  <th scope="col">Jenis</th>
                  <th scope="col" class="num">Jumlah</th>
                  <th scope="col" class="num">Harga</th>
                  <th scope="col" class="num">Total</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="tx in transactions" :key="tx.id">
                  <td data-label="Tanggal">{{ dateFormat.format(new Date(tx.created_at)) }}</td>
                  <td data-label="Jenis">
                    <span class="badge" :class="tx.type === 'buy' ? 'badge-buy' : 'badge-sell'">
                      {{ tx.type === 'buy' ? 'Beli' : 'Jual' }}
                    </span>
                  </td>
                  <td data-label="Jumlah" class="num">{{ formatAmount(tx.amount) }} {{ symbol }}</td>
                  <td data-label="Harga" class="num">{{ formatPrice(tx.price_usd) }}</td>
                  <td data-label="Total" class="num">{{ formatUsd(tx.total_usd) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>
      </div>
    </template>
  </section>
</template>

<style scoped>
.tx-page {
  max-width: 1040px;
}

.tx-head {
  margin: 8px 0 20px;
}

.tx-head .eyebrow {
  margin: 0 0 4px;
}

.unit {
  font-size: 0.95rem;
  font-weight: 600;
  color: var(--text-muted);
}

.tx-stats .stat-value {
  font-size: 1.3rem;
  overflow-wrap: anywhere;
  white-space: normal;
}

/* Mobile dulu: form di atas, riwayat di bawah. */
.tx-layout {
  display: grid;
  gap: 24px;
  align-items: start;
}

.tx-form {
  max-width: none;
  padding: 20px;
}

.tx-form h2,
.tx-history h2 {
  margin-bottom: 14px;
}

/* ── Pilihan Beli/Jual ─────────────────────────────── */
.segmented {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 4px;
  margin: 0 0 16px;
  padding: 4px;
  border: 1px solid var(--border);
  border-radius: 10px;
  background: var(--surface-2);
}

.segmented label {
  position: relative;
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 44px;
  border-radius: 8px;
  color: var(--text-muted);
  font-weight: 600;
  cursor: pointer;
  transition: background-color 0.15s ease, color 0.15s ease;
}

.segmented input {
  position: absolute;
  opacity: 0;
  pointer-events: none;
}

.segmented label.active {
  background: var(--surface);
  color: var(--up);
  box-shadow: 0 1px 3px rgb(0 0 0 / 12%);
}

.segmented label.sell.active {
  color: var(--down);
}

.segmented label:has(input:focus-visible) {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

.field-row {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  gap: 8px;
}

.link-btn {
  padding: 0;
  border: 0;
  background: none;
  color: var(--accent);
  font: inherit;
  font-size: 0.82rem;
  font-weight: 600;
  cursor: pointer;
  text-decoration: underline;
}

.hint {
  display: block;
  margin-top: 4px;
  color: var(--text-muted);
  font-size: 0.8rem;
}

input[aria-invalid='true'] {
  border-color: var(--down);
}

.preview {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  margin: 4px 0 16px;
  padding: 12px 14px;
  border-radius: 10px;
  background: var(--surface-2);
  color: var(--text-muted);
}

.preview strong {
  color: var(--text);
  font-size: 1.15rem;
}

.btn-block {
  min-height: 44px;
}

.btn-sell {
  background: var(--down);
  border-color: var(--down);
}

.btn-sell:hover:not(:disabled) {
  filter: brightness(0.92);
  background: var(--down);
}

.formula {
  margin: 16px 0 0;
  color: var(--text-muted);
  font-size: 0.82rem;
}

/* ── Riwayat ───────────────────────────────────────── */
.count {
  display: inline-block;
  min-width: 1.6em;
  padding: 0 6px;
  margin-left: 4px;
  border-radius: 999px;
  background: var(--surface-2);
  color: var(--text-muted);
  font-size: 0.8rem;
  text-align: center;
  vertical-align: middle;
}

.badge {
  display: inline-block;
  padding: 2px 10px;
  border-radius: 999px;
  font-size: 0.8rem;
  font-weight: 700;
}

.badge-buy {
  color: var(--up);
  background: color-mix(in srgb, var(--up) 14%, transparent);
}

.badge-sell {
  color: var(--down);
  background: color-mix(in srgb, var(--down) 14%, transparent);
}

/* HP: kartu angka lebih ringkas, tiap baris riwayat jadi kartu tanpa scroll ke samping. */
@media (max-width: 640px) {
  .tx-stats {
    grid-template-columns: 1fr 1fr;
    gap: 10px;
  }

  .tx-stats .stat {
    padding: 12px 14px;
  }

  .tx-stats .stat:first-child {
    grid-column: 1 / -1;
  }

  .tx-stats .stat-value {
    font-size: 1.1rem;
  }

  .history-table thead {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip: rect(0 0 0 0);
  }

  .history-table tr {
    display: block;
    padding: 10px 14px;
    border-bottom: 1px solid var(--border);
  }

  .history-table tbody tr:last-child {
    border-bottom: none;
  }

  .history-table td {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 4px 0;
    border: 0;
  }

  .history-table td::before {
    content: attr(data-label);
    color: var(--text-muted);
    font-size: 0.82rem;
    font-weight: 600;
  }
}

/* Desktop: form di kiri (tetap terlihat saat scroll), riwayat di kanan. */
@media (min-width: 900px) {
  .tx-layout {
    grid-template-columns: minmax(320px, 380px) 1fr;
    gap: 28px;
  }

  .tx-form {
    position: sticky;
    top: 24px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .segmented label {
    transition: none;
  }
}
</style>
