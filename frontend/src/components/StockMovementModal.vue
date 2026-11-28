<template>
  <div class="modal-backdrop" @click.self="$emit('close')">
    <div class="modal-card stock-modal-card">
      <div class="modal-header">
        <div>
          <h3>Stock Movements — {{ item.title }}</h3>
          <small>
            Current Stock: <strong>{{ currentAmount }} units</strong>
            &nbsp;|&nbsp;
            Daily Outbound Remaining (UTC):
            <strong>{{ dailyOutRemaining }} / 3</strong>
          </small>
        </div>
        <button class="close-btn" @click="$emit('close')">&times;</button>
      </div>

      <div class="modal-body">
        <div v-if="successBanner" class="alert alert-success">
          <span>{{ successBanner }}</span>
          <button type="button" @click="successBanner = ''">&times;</button>
        </div>

        <div v-if="generalError" class="alert alert-danger">
          <span>{{ generalError }}</span>
          <button type="button" @click="generalError = ''">&times;</button>
        </div>

        <form @submit.prevent="handleSubmit" class="movement-form">
          <div class="form-row">
            <div class="form-group">
              <label for="mov-type">Type *</label>
              <select id="mov-type" v-model="form.type" required>
                <option value="in">Inbound (+)</option>
                <option value="out">Outbound (-)</option>
              </select>
              <div v-if="errors.type" class="invalid-feedback">
                {{ errors.type[0] }}
              </div>
            </div>

            <div class="form-group">
              <label for="mov-qty">Quantity *</label>
              <input
                id="mov-qty"
                v-model.number="form.quantity"
                type="number"
                min="1"
                required
              />
              <div v-if="errors.quantity" class="invalid-feedback">
                {{ errors.quantity[0] }}
              </div>
            </div>

            <div class="form-group">
              <label for="mov-ref">Reference Code *</label>
              <input
                id="mov-ref"
                v-model="form.reference_code"
                type="text"
                maxlength="32"
                placeholder="e.g. OUT-001"
                required
              />
              <div v-if="errors.reference_code" class="invalid-feedback">
                {{ errors.reference_code[0] }}
              </div>
            </div>
          </div>

          <div class="form-row-note">
            <div class="form-group" style="flex: 1;">
              <label for="mov-note">Note (Optional)</label>
              <input
                id="mov-note"
                v-model="form.note"
                type="text"
                maxlength="500"
                placeholder="Reason for stock adjustment..."
              />
              <div v-if="errors.note" class="invalid-feedback">
                {{ errors.note[0] }}
              </div>
            </div>
            <button type="submit" class="btn submit-btn" :disabled="submitting">
              {{ submitting ? 'Recording...' : 'Record Movement' }}
            </button>
          </div>
        </form>

        <div class="history-section">
          <h4>Movement History</h4>
          <p v-if="loadingHistory">Loading movements...</p>
          <p v-else-if="movements.length === 0">No stock movements recorded yet.</p>
          <div v-else class="table-scroll">
            <table>
              <thead>
                <tr>
                  <th>Reference</th>
                  <th>Type</th>
                  <th>Qty</th>
                  <th>Note</th>
                  <th>Recorded (UTC)</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="mov in movements" :key="mov.id">
                  <td><code>{{ mov.reference_code }}</code></td>
                  <td>
                    <strong :class="mov.type === 'in' ? 'text-in' : 'text-out'">
                      {{ mov.type.toUpperCase() }}
                    </strong>
                  </td>
                  <td>{{ mov.type === 'in' ? '+' : '-' }}{{ mov.quantity }}</td>
                  <td>{{ mov.note || '-' }}</td>
                  <td>{{ formatUtc(mov.created_at) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn" @click="$emit('close')">Close</button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue'
import apiClient from '../api/client'

const props = defineProps({
  item: {
    type: Object,
    required: true,
  },
})

const emit = defineEmits(['close', 'updated'])

const currentAmount = ref(props.item.amount)
const dailyOutRemaining = ref(3)
const movements = ref([])
const loadingHistory = ref(true)
const submitting = ref(false)
const generalError = ref('')
const successBanner = ref('')
const errors = ref({})

function generateReferenceCode(type) {
  const prefix = type === 'in' ? 'IN' : 'OUT'
  const suffix = Math.random().toString(36).slice(2, 8).toUpperCase()
  return `${prefix}-${suffix}`
}

const form = reactive({
  type: 'out',
  quantity: 1,
  reference_code: generateReferenceCode('out'),
  note: '',
})

function formatUtc(dateStr) {
  if (!dateStr) return '-'
  return new Date(dateStr).toISOString().replace('T', ' ').slice(0, 19)
}

async function fetchMovements() {
  loadingHistory.value = true
  try {
    const res = await apiClient.get(`/items/${props.item.id}/movements`)
    movements.value = res.data.data || []
    if (res.data.item) {
      currentAmount.value = res.data.item.amount
    }
    if (res.data.daily_out_remaining !== undefined) {
      dailyOutRemaining.value = res.data.daily_out_remaining
    }
  } catch (err) {
    generalError.value = err.response?.data?.message || 'Failed to load stock movements.'
  } finally {
    loadingHistory.value = false
  }
}

async function handleSubmit() {
  submitting.value = true
  generalError.value = ''
  successBanner.value = ''
  errors.value = {}

  try {
    const res = await apiClient.post(`/items/${props.item.id}/movements`, {
      type: form.type,
      quantity: form.quantity,
      reference_code: form.reference_code,
      note: form.note || null,
    })

    const created = res.data.data
    movements.value.unshift(created)
    currentAmount.value = res.data.item.amount
    dailyOutRemaining.value = res.data.daily_out_remaining
    successBanner.value = res.data.message || 'Stock movement recorded.'

    emit('updated', res.data.item)

    form.quantity = 1
    form.note = ''
    form.reference_code = generateReferenceCode(form.type)
  } catch (err) {
    if (err.response && err.response.status === 422) {
      errors.value = err.response.data.errors || {}
      generalError.value = err.response.data.message || 'Validation failed.'
    } else {
      generalError.value = err.response?.data?.message || 'Failed to record stock movement.'
    }
  } finally {
    submitting.value = false
  }
}

onMounted(() => {
  fetchMovements()
})
</script>

<style scoped>
.modal-backdrop {
  position: fixed;
  inset: 0;
  background-color: rgba(0, 0, 0, 0.45);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
  z-index: 50;
}

.stock-modal-card {
  background: white;
  border: 1px solid black;
  border-radius: 8px;
  width: 100%;
  max-width: 720px;
  max-height: 90vh;
  padding: 1.5rem;
  display: flex;
  flex-direction: column;
  gap: 1rem;
}

.modal-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  border-bottom: 1px solid black;
  padding-bottom: 0.5rem;
}

.close-btn {
  background: none;
  border: none;
  font-size: 1.4rem;
  cursor: pointer;
  line-height: 1;
}

.modal-body {
  display: flex;
  flex-direction: column;
  gap: 1rem;
  overflow-y: auto;
}

.movement-form {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
  padding: 0.75rem;
  border: 1px solid black;
  border-radius: 6px;
}

.form-row {
  display: grid;
  grid-template-columns: 1fr 1fr 1.5fr;
  gap: 0.75rem;
}

.form-row-note {
  display: flex;
  gap: 0.75rem;
  align-items: flex-end;
}

.submit-btn {
  white-space: nowrap;
  height: 36px;
}

select {
  border: 1px solid black;
  padding: 0.4rem;
  border-radius: 4px;
  width: 100%;
  font: inherit;
  background: white;
}

.history-section {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}

.table-scroll {
  max-height: 240px;
  overflow-y: auto;
}

.text-in {
  color: green;
}

.text-out {
  color: red;
}

.modal-footer {
  display: flex;
  justify-content: flex-end;
  padding-top: 0.75rem;
  border-top: 1px solid black;
}
</style>
