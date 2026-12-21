<template>
  <BasePage>
    <BasePageHeader :title="$t('invoices.title')" :help="$t(viewMode === 'recurring' ? 'page_help.recurring_invoices' : 'page_help.invoices')" :help-title="$t(viewMode === 'recurring' ? 'recurring_invoices.title' : 'invoices.title')">
      <template v-if="invoiceViews.length > 1" #title-suffix>
        <BaseViewSwitcher
          :model-value="viewMode"
          primary-value="one-time"
          :label="$t('invoices.title')"
          :options="invoiceViews"
          @update:model-value="setViewMode"
        />
      </template>
      <BaseBreadcrumb>
        <BaseBreadcrumbItem :title="$t('general.home')" to="dashboard" />
        <BaseBreadcrumbItem :title="$t('invoices.invoice', 2)" to="#" active />
      </BaseBreadcrumb>

      <template #actions>
        <BaseButton
          v-show="viewMode === 'recurring' ? recurringInvoiceStore.totalRecurringInvoices : invoiceStore.invoiceTotalCount"
          variant="primary-outline"
          :aria-expanded="showFilters"
          @click="toggleFilter"
        >
          {{ $t('general.filter') }}
          <template #right="slotProps">
            <BaseIcon
              v-if="!showFilters"
              name="FunnelIcon"
              :class="slotProps.class"
            />
            <BaseIcon v-else name="XMarkIcon" :class="slotProps.class" />
          </template>
        </BaseButton>

        <router-link
          v-if="canCreate"
          :to="viewMode === 'recurring' ? 'invoices/create?recurring=1' : 'invoices/create'"
          class="inline-flex rounded-lg"
        >
          <BaseButton tag="span" variant="primary">
            <template #left="slotProps">
              <BaseIcon name="PlusIcon" :class="slotProps.class" />
            </template>
            {{ $t('invoices.new_invoice') }}
          </BaseButton>
        </router-link>
      </template>
    </BasePageHeader>

    <!-- Filters (one-time) -->
    <BaseFilterWrapper
      v-show="showFilters && (viewMode === 'one-time' || activeExtensionView?.filter)"
      :row-on-xl="true"
      @clear="clearFilter"
    >
      <BaseInputGroup v-if="userStore.hasAbilities('view-customer')" :label="$t('customers.customer', 1)">
        <BaseCustomerSelectInput
          v-model="filters.customer_id"
          :placeholder="$t('customers.type_or_click')"
          value-prop="id"
          label="name"
        />
      </BaseInputGroup>

      <BaseInputGroup :label="$t('invoices.status')">
        <BaseMultiselect
          v-model="filters.status"
          :groups="true"
          :options="statusOptions"
          searchable
          :placeholder="$t('general.select_a_status')"
          @update:model-value="setActiveTab"
          @remove="clearStatusSearch()"
        />
      </BaseInputGroup>

      <BaseInputGroup :label="$t('general.from')">
        <BaseDatePicker
          v-model="filters.from_date"
          :calendar-button="true"
          calendar-button-icon="calendar"
        />
      </BaseInputGroup>

      <div
        class="hidden w-4 h-px mb-5 shrink-0 bg-line-strong xl:block"
      />

      <BaseInputGroup :label="$t('general.to')">
        <BaseDatePicker
          v-model="filters.to_date"
          :calendar-button="true"
          calendar-button-icon="calendar"
        />
      </BaseInputGroup>

      <BaseInputGroup :label="$t('invoices.invoice_number')">
        <BaseInput v-model="filters.invoice_number">
          <template #left="slotProps">
            <BaseIcon name="HashtagIcon" :class="slotProps.class" />
          </template>
        </BaseInput>
      </BaseInputGroup>
    </BaseFilterWrapper>

    <!-- Filters (recurring) -->
    <BaseFilterWrapper
      v-show="showFilters && viewMode === 'recurring'"
      @clear="clearRecurringFilter"
    >
      <BaseInputGroup v-if="userStore.hasAbilities('view-customer')" :label="$t('customers.customer', 1)">
        <BaseCustomerSelectInput
          v-model="recurringFilters.customer_id"
          :placeholder="$t('customers.type_or_click')"
          value-prop="id"
          label="name"
        />
      </BaseInputGroup>

      <BaseInputGroup :label="$t('recurring_invoices.status')">
        <BaseMultiselect
          v-model="recurringFilters.status"
          :options="recurringStatusList"
          searchable
          :placeholder="$t('general.select_a_status')"
          @update:model-value="setRecurringActiveTab"
          @remove="clearRecurringStatusSearch()"
        />
      </BaseInputGroup>

      <BaseInputGroup :label="$t('general.from')">
        <BaseDatePicker
          v-model="recurringFilters.from_date"
          :calendar-button="true"
          calendar-button-icon="calendar"
        />
      </BaseInputGroup>

      <div
        class="hidden w-4 h-px mb-5 shrink-0 bg-line-strong xl:block"
      />

      <BaseInputGroup :label="$t('general.to')">
        <BaseDatePicker
          v-model="recurringFilters.to_date"
          :calendar-button="true"
          calendar-button-icon="calendar"
        />
      </BaseInputGroup>
    </BaseFilterWrapper>

    <!-- One-time invoices section -->
    <template v-if="viewMode === 'one-time' || activeExtensionView?.filter">
      <!-- Empty State -->
      <BaseEmptyPlaceholder
        v-show="showEmptyScreen"
        art="invoice"
        :ghost="6"
        :title="$t('invoices.no_invoices')"
        :description="$t('invoices.empty_description')"
      >
        <template v-if="canCreate" #actions>
          <BaseButton
            variant="primary"
            @click="$router.push('/admin/invoices/create')"
          >
            <template #left="slotProps">
              <BaseIcon name="PlusIcon" :class="slotProps.class" />
            </template>
            {{ $t('invoices.add_new_invoice') }}
          </BaseButton>
        </template>
      </BaseEmptyPlaceholder>

      <!-- Table -->
      <div v-show="!showEmptyScreen" class="relative flex flex-col gap-4 table-container">
        <BaseTabGroup @change="setStatusFilter">
          <BaseTab :title="$t('general.all')" filter="" />
          <BaseTab :title="$t('general.draft')" filter="DRAFT" />
          <BaseTab :title="$t('general.sent')" filter="SENT" />
          <BaseTab :title="$t('general.due')" filter="DUE" />
        </BaseTabGroup>

        <BaseTable
          ref="tableRef"
          :key="tableKey"
          :no-results-message="$t('invoices.no_matching_invoices')"
          :data="fetchData"
          :columns="invoiceColumns"
          :placeholder-count="invoiceStore.invoiceTotalCount >= 20 ? 10 : 5"
          :row-to="invoiceLink"
          :selected-count="canDelete ? invoiceStore.selectedInvoices.length : 0"
        >
          <template #bulk-actions>
            <BaseButton size="xs" variant="white" @click="removeMultipleInvoices">
              <template #left="slotProps">
                <BaseIcon name="TrashIcon" :class="slotProps.class" />
              </template>
              {{ $t('general.delete') }}
            </BaseButton>
          </template>

          <template #header>
            <div class="absolute items-center start-6 top-3.5 select-none">
              <BaseCheckbox
                v-model="invoiceStore.selectAllField"
                :aria-label="$t('general.select_all')"
                variant="primary"
                @change="invoiceStore.selectAllInvoices"
              />
            </div>
          </template>

          <template #cell-checkbox="{ row }">
            <div class="relative block">
              <BaseCheckbox
                :id="row.id"
                v-model="selectField"
                :aria-label="$t('general.select_named', { name: row.data.invoice_number })"
                :value="row.data.id"
              />
            </div>
          </template>

          <template #cell-name="{ row }">
            <router-link
              v-if="row.data.customer?.id"
              :to="`/admin/customers/${row.data.customer.id}/view`"
              class="font-medium text-heading hover:text-primary-600"
            >
              {{ row.data.customer.name }}
            </router-link>
            <span v-else>{{ row.data.customer?.name ?? '-' }}</span>
          </template>

          <template #cell-invoice_number="{ row }">
            <router-link
              :to="{ path: `invoices/${row.data.id}/view` }"
              class="font-medium text-primary-600 hover:text-primary-700"
            >
              {{ row.data.invoice_number }}
            </router-link>
            <span
              v-if="row.data.type === 'CREDIT_NOTE'"
              class="inline-block ms-2 px-2 py-0.5 text-xs font-medium rounded-md bg-status-red-bg text-status-red"
            >
              {{ $t('invoices.credit_note') }}
            </span>
            <ExtensionSlot
              name="entity"
              entity="invoice"
              area="listRows"
              :context="invoiceListRowContext(row.data)"
            />
          </template>

          <template #cell-invoice_date="{ row }">
            {{ row.data.formatted_invoice_date }}
          </template>

          <template #cell-total="{ row }">
            <BaseFormatMoney
              :amount="row.data.total"
              :currency="row.data.customer.currency"
            />
          </template>

          <template #cell-status="{ row }">
            <BaseInvoiceStatusBadge :status="row.data.status">
              <BaseInvoiceStatusLabel :status="row.data.status" />
            </BaseInvoiceStatusBadge>
          </template>

          <template #cell-due_amount="{ row }">
            <div class="flex items-center justify-between gap-3">
              <BaseFormatMoney
                :amount="row.data.due_amount"
                :currency="row.data.currency"
              />

              <BasePaidStatusBadge
                v-if="row.data.overdue"
                status="OVERDUE"
              >
                {{ $t('invoices.overdue') }}
              </BasePaidStatusBadge>

              <!-- An invoice reversed in full by credit notes is settled but
                   NOT genuinely paid: show a distinct "Cancelled" badge
                   instead of the generic paid badge so the two can't be
                   confused. -->
              <span
                v-if="row.data.type !== 'CREDIT_NOTE' && row.data.credited_status === 'FULL'"
                class="inline-block px-2 py-0.5 text-xs font-medium rounded-md bg-status-yellow-bg text-status-yellow whitespace-nowrap"
              >
                {{ $t('invoices.cancelled') }}
              </span>

              <BasePaidStatusBadge
                v-else
                :status="row.data.paid_status"
              >
                <BaseInvoiceStatusLabel :status="row.data.paid_status" />
              </BasePaidStatusBadge>

              <!-- A partly credited invoice still has a real paid status, so
                   this badge sits ALONGSIDE it rather than replacing it. -->
              <span
                v-if="row.data.type !== 'CREDIT_NOTE' && row.data.credited_status === 'PARTIAL'"
                class="inline-block px-2 py-0.5 text-[11px] font-medium rounded-md bg-status-yellow-bg text-status-yellow whitespace-nowrap"
              >
                {{ $t('invoices.partially_credited') }}
              </span>
            </div>
          </template>

          <!-- Phones: the one status that matters at a glance -->
          <template #cell-mobile_status="{ row }">
            <BasePaidStatusBadge v-if="row.data.overdue" status="OVERDUE">
              {{ $t('invoices.overdue') }}
            </BasePaidStatusBadge>
            <BaseInvoiceStatusBadge v-else-if="row.data.status === 'DRAFT'" status="DRAFT">
              <BaseInvoiceStatusLabel status="DRAFT" />
            </BaseInvoiceStatusBadge>
            <BasePaidStatusBadge v-else :status="row.data.paid_status">
              <BaseInvoiceStatusLabel :status="row.data.paid_status" />
            </BasePaidStatusBadge>
          </template>

          <template v-if="hasAtLeastOneAbility" #cell-actions="{ row }">
            <InvoiceDropdown
              :row="row.data"
              :table="tableRef"
              :can-edit="canEdit"
              :can-view="canView"
              :can-create="canCreate"
              :can-delete="canDelete"
              :can-send="canSend"
              :can-create-payment="canCreatePayment"
              :can-create-estimate="canCreateEstimate"
            />
          </template>
        </BaseTable>
      </div>
    </template>

    <component
      :is="activeExtensionView.component"
      v-else-if="activeExtensionView?.component"
    />

    <!-- Recurring invoices section -->
    <template v-else-if="viewMode === 'recurring' && canViewRecurring">
      <!-- Empty State -->
      <BaseEmptyPlaceholder
        v-show="showRecurringEmptyScreen"
        art="recurring"
        :ghost="6"
        :title="$t('recurring_invoices.no_invoices')"
        :description="$t('recurring_invoices.empty_description')"
      >
        <template v-if="canCreate" #actions>
          <BaseButton
            variant="primary"
            @click="$router.push('/admin/invoices/create?recurring=1')"
          >
            <template #left="slotProps">
              <BaseIcon name="PlusIcon" :class="slotProps.class" />
            </template>
            {{ $t('recurring_invoices.add_new_invoice') }}
          </BaseButton>
        </template>
      </BaseEmptyPlaceholder>

      <div v-show="!showRecurringEmptyScreen" class="relative flex flex-col gap-4 table-container">
        <BaseTabGroup @change="setRecurringStatusFilter">
          <BaseTab :title="$t('recurring_invoices.all')" filter="ALL" />
          <BaseTab :title="$t('recurring_invoices.active')" filter="ACTIVE" />
          <BaseTab :title="$t('recurring_invoices.on_hold')" filter="ON_HOLD" />
        </BaseTabGroup>

        <BaseTable
          ref="recurringTableRef"
          :no-results-message="$t('recurring_invoices.no_matching_invoices')"
          :data="fetchRecurringData"
          :columns="recurringColumns"
          :placeholder-count="recurringInvoiceStore.totalRecurringInvoices >= 20 ? 10 : 5"
          :row-to="recurringInvoiceLink"
          :selected-count="canRecurringDelete ? recurringInvoiceStore.selectedRecurringInvoices.length : 0"
        >
          <template #bulk-actions>
            <BaseButton size="xs" variant="white" @click="removeMultipleRecurringInvoices">
              <template #left="slotProps">
                <BaseIcon name="TrashIcon" :class="slotProps.class" />
              </template>
              {{ $t('general.delete') }}
            </BaseButton>
          </template>

          <template #header>
            <div class="absolute items-center start-6 top-3.5 select-none">
              <BaseCheckbox
                v-model="recurringInvoiceStore.selectAllField"
                :aria-label="$t('general.select_all')"
                variant="primary"
                @change="recurringInvoiceStore.selectAllRecurringInvoices"
              />
            </div>
          </template>

          <template #cell-checkbox="{ row }">
            <div class="relative block">
              <BaseCheckbox
                :id="row.id"
                v-model="recurringSelectField"
                :aria-label="$t('general.select_named', { name: row.data.customer?.name ?? row.data.id })"
                :value="row.data.id"
              />
            </div>
          </template>

          <!-- starts_at column -->
          <template #cell-starts_at="{ row }">
            {{ row.data.formatted_starts_at }}
          </template>

          <!-- customer column -->
          <template #cell-customer="{ row }">
            <router-link
              v-if="row.data.customer?.id"
              :to="`/admin/customers/${row.data.customer.id}/view`"
              class="flex flex-col"
            >
              <span class="font-medium text-primary-500 hover:text-primary-600">
                {{ row.data.customer.name }}
              </span>
              <span v-if="row.data.customer.contact_name" class="text-xs text-subtle">
                {{ row.data.customer.contact_name }}
              </span>
            </router-link>
            <span v-else>-</span>
          </template>

          <!-- frequency column -->
          <template #cell-frequency="{ row }">
            {{ getFrequencyLabel(row.data.frequency) }}
          </template>

          <!-- status column -->
          <template #cell-status="{ row }">
            <BaseRecurringInvoiceStatusBadge :status="row.data.status" class="px-3 py-1">
              <BaseRecurringInvoiceStatusLabel :status="row.data.status" />
            </BaseRecurringInvoiceStatusBadge>
          </template>

          <!-- total column -->
          <template #cell-total="{ row }">
            <BaseFormatMoney
              :amount="row.data.total"
              :currency="row.data.customer?.currency"
            />
          </template>

          <!-- actions column -->
          <template v-if="hasRecurringAtLeastOneAbility" #cell-actions="{ row }">
            <RecurringInvoiceDropdown
              :row="row.data"
              :table="recurringTableRef"
              :can-edit="canRecurringEdit"
              :can-view="canRecurringView"
              :can-delete="canRecurringDelete"
            />
          </template>
        </BaseTable>
      </div>
    </template>
  </BasePage>

  <SendInvoiceModal />
  <CreditNoteModal />
</template>

<script setup lang="ts">
import BaseViewSwitcher, { type ViewSwitcherOption } from '@/scripts/components/base/BaseViewSwitcher.vue'
import type { ColumnDef } from '@/scripts/components/table/DataTable.vue'
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { debouncedWatch } from '@vueuse/core'
import { useInvoiceStore } from '../store'
import { useRecurringInvoiceStore } from '../../recurring-invoices/store'
import InvoiceDropdown from '../components/InvoiceDropdown.vue'
import SendInvoiceModal from '../components/SendInvoiceModal.vue'
import CreditNoteModal from '../components/CreditNoteModal.vue'
import RecurringInvoiceDropdown from '../../recurring-invoices/components/RecurringInvoiceDropdown.vue'
import ExtensionSlot from '@/scripts/extensions/ExtensionSlot.vue'
import {
  entityListRowContext,
  entityListViews,
  loadEntityListMetadata,
} from '@/scripts/extensions/runtime'
import type { EntityRecord } from '@/scripts/extensions/types'
import { useUserStore } from '../../../../stores/user.store'
import { useDialogStore } from '../../../../stores/dialog.store'
import type { Invoice } from '../../../../types/domain/invoice'
import type { RecurringInvoice } from '../../../../types/domain/recurring-invoice'

interface Props {
  canCreate?: boolean
  canEdit?: boolean
  canView?: boolean
  canDelete?: boolean
  canSend?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  canCreate: false,
  canEdit: false,
  canView: false,
  canDelete: false,
  canSend: false,
})

const ABILITIES = {
  CREATE: 'create-invoice',
  EDIT: 'edit-invoice',
  VIEW: 'view-invoice',
  DELETE: 'delete-invoice',
  SEND: 'send-invoice',
} as const

const RECURRING_ABILITIES = {
  CREATE: 'create-recurring-invoice',
  EDIT: 'edit-recurring-invoice',
  VIEW: 'view-recurring-invoice',
  DELETE: 'delete-recurring-invoice',
} as const

const invoiceStore = useInvoiceStore()
const recurringInvoiceStore = useRecurringInvoiceStore()
const userStore = useUserStore()
const dialogStore = useDialogStore()
const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const moduleInvoiceViews = entityListViews('invoice')
const invoiceRowMetadata = ref<Record<number, Record<string, unknown>>>({})

// ----------------------------------------------------------------
// Recurring invoice ability
// ----------------------------------------------------------------

const canViewRecurring = computed<boolean>(() => {
  return userStore.hasAbilities(RECURRING_ABILITIES.VIEW)
})

// ----------------------------------------------------------------
// View mode toggle
// ----------------------------------------------------------------

const storedViewMode = localStorage.getItem('invoiceViewMode')
const viewMode = ref<string>(
  storedViewMode === 'recurring' && !canViewRecurring.value ? 'one-time' : (storedViewMode ?? 'one-time')
)
const activeExtensionView = computed(() => {
  const id = viewMode.value.startsWith('extension:') ? viewMode.value.slice('extension:'.length) : ''
  return moduleInvoiceViews.value.find((view) => view.id === id)
})

watch(moduleInvoiceViews, () => {
  if (viewMode.value.startsWith('extension:') && !activeExtensionView.value) {
    viewMode.value = 'one-time'
  }
})

onMounted(() => {
  if (route.query.view === 'recurring' && canViewRecurring.value) {
    viewMode.value = 'recurring'
  }
  recurringInvoiceStore.initFrequencies(t)
})

const invoiceViews = computed<ViewSwitcherOption[]>(() => [
  {value: 'one-time', label: t('view_switcher.one_time'), icon: 'DocumentTextIcon'},
  ...(canViewRecurring.value ? [{value: 'recurring', label: t('view_switcher.recurring'), icon: 'ArrowPathIcon'}] : []),
  ...moduleInvoiceViews.value.map((view) => ({
    value: `extension:${view.id}`,
    label: view.label,
    icon: view.icon,
  })),
])

function setViewMode(mode: string): void {
  if (mode !== 'one-time' && mode !== 'recurring' && !mode.startsWith('extension:')) return
  if (mode === 'recurring' && !canViewRecurring.value) return
  if (mode.startsWith('extension:') && !moduleInvoiceViews.value.some((view) => `extension:${view.id}` === mode)) return
  viewMode.value = mode
  localStorage.setItem('invoiceViewMode', mode)
  tableKey.value += 1
  router.replace({
    query: mode === 'recurring' ? { view: 'recurring' } : {},
  })
}

// ----------------------------------------------------------------
// One-time invoice state
// ----------------------------------------------------------------

const tableRef = ref<{ refresh: () => void } | null>(null)
const tableKey = ref<number>(0)
const showFilters = ref<boolean>(false)
const isRequestOngoing = ref<boolean>(true)
const activeTab = ref<string>('general.draft')

interface StatusOption {
  label: string
  value: string
}

interface StatusGroup {
  label: string
  options: StatusOption[]
}

const statusOptions = ref<StatusGroup[]>([
  {
    label: t('invoices.status'),
    options: [
      { label: t('general.draft'), value: 'DRAFT' },
      { label: t('general.due'), value: 'DUE' },
      { label: t('general.sent'), value: 'SENT' },
      { label: t('invoices.viewed'), value: 'VIEWED' },
      { label: t('invoices.completed'), value: 'COMPLETED' },
    ],
  },
  {
    label: t('invoices.paid_status'),
    options: [
      { label: t('invoices.unpaid'), value: 'UNPAID' },
      { label: t('invoices.paid'), value: 'PAID' },
      { label: t('invoices.partially_paid'), value: 'PARTIALLY_PAID' },
    ],
  },
])

interface InvoiceFilters {
  customer_id: string | number
  status: string
  from_date: string
  to_date: string
  invoice_number: string
}

const filters = reactive<InvoiceFilters>({
  customer_id: '',
  status: '',
  from_date: '',
  to_date: '',
  invoice_number: '',
})

const showEmptyScreen = computed<boolean>(
  () => !(activeExtensionView.value?.filter ? filteredInvoiceCount.value : invoiceStore.invoiceTotalCount)
    && !isRequestOngoing.value,
)
const filteredInvoiceCount = ref<number>(0)

const selectField = computed<number[]>({
  get: () => invoiceStore.selectedInvoices,
  set: (value: number[]) => {
    invoiceStore.selectInvoice(value)
  },
})

const canCreate = computed<boolean>(() => {
  return props.canCreate || userStore.hasAbilities(ABILITIES.CREATE)
})

const canEdit = computed<boolean>(() => {
  return props.canEdit || userStore.hasAbilities(ABILITIES.EDIT)
})

const canView = computed<boolean>(() => {
  return props.canView || userStore.hasAbilities(ABILITIES.VIEW)
})

const canDelete = computed<boolean>(() => {
  return props.canDelete || userStore.hasAbilities(ABILITIES.DELETE)
})

const canSend = computed<boolean>(() => {
  return props.canSend || userStore.hasAbilities(ABILITIES.SEND)
})

const canCreatePayment = computed<boolean>(() => {
  return userStore.hasAbilities('create-payment')
})

const canCreateEstimate = computed<boolean>(() => {
  return userStore.hasAbilities('create-estimate')
})

const hasAtLeastOneAbility = computed<boolean>(() => {
  return canDelete.value || canEdit.value || canView.value || canSend.value
})

type TableColumn = Omit<ColumnDef, 'label'> & { label?: string }

const invoiceColumns = computed<TableColumn[]>(() => [
  {
    key: 'checkbox',
    thClass: 'extra w-10',
    tdClass: 'font-medium text-heading',
    placeholderClass: 'w-10',
    sortable: false,
  },
  {
    key: 'invoice_date',
    label: t('invoices.date'),
    thClass: 'extra',
    mobile: 'subtitle',
  },
  { key: 'invoice_number', label: t('invoices.number'), mobile: 'subtitle' },
  { key: 'name', label: t('invoices.customer'), mobile: 'title' },
  { key: 'status', label: t('invoices.status') },
  {
    key: 'due_amount',
    label: t('dashboard.recent_invoices_card.amount_due'),
  },
  {
    key: 'total',
    label: t('invoices.total'),
    tdClass: 'font-medium text-heading',
    align: 'end',
    mobile: 'trailing',
  },
  { key: 'mobile_status', hidden: true, sortable: false, mobile: 'badge' },
  {
    key: 'actions',
    tdClass: 'text-end text-sm font-medium w-12',
    thClass: 'text-end',
    sortable: false,
    mobile: 'actions',
  },
])

function invoiceLink(row: { id?: number | string }): string {
  return `/admin/invoices/${row.id}/view`
}

function toEntityRecord(invoice: Invoice): EntityRecord {
  return Object.freeze({
    entity: 'invoice',
    id: invoice.id,
    number: invoice.invoice_number,
    status: invoice.status,
    paid_status: invoice.paid_status,
    type: invoice.type,
    customer_id: invoice.customer_id,
    total: invoice.total,
    due_amount: invoice.due_amount,
    currency_code: invoice.currency?.code ?? null,
    related_invoice_id: invoice.related_invoice_id,
  })
}

function invoiceListRowContext(invoice: Invoice) {
  const record = toEntityRecord(invoice)

  return entityListRowContext(
    record,
    invoiceRowMetadata.value[invoice.id] ?? {},
    (ability) => userStore.hasAbilities(ability),
    refreshTable,
  )
}

debouncedWatch(filters, () => setFilters(), { debounce: 500 })

onUnmounted(() => {
  if (invoiceStore.selectAllField) {
    invoiceStore.selectAllInvoices()
  }
  if (recurringInvoiceStore.selectAllField) {
    recurringInvoiceStore.selectAllRecurringInvoices()
  }
})

function clearStatusSearch(): void {
  filters.status = ''
  refreshTable()
}

function refreshTable(): void {
  tableRef.value?.refresh()
}

interface FetchParams {
  page: number
  filter: Record<string, unknown>
  sort: { fieldName?: string; order?: string }
}

interface FetchResult {
  data: Invoice[]
  pagination: {
    totalPages: number
    currentPage: number
    totalCount: number
    limit: number
  }
}

async function fetchData({ page, sort }: FetchParams): Promise<FetchResult> {
  const data = {
    customer_id: filters.customer_id ? Number(filters.customer_id) : undefined,
    status: filters.status || undefined,
    from_date: filters.from_date || undefined,
    to_date: filters.to_date || undefined,
    invoice_number: filters.invoice_number || undefined,
    orderByField: sort.fieldName || 'created_at',
    orderBy: (sort.order || 'desc') as 'asc' | 'desc',
    page,
    ...(activeExtensionView.value?.filter
      ? { [activeExtensionView.value.filter.key]: activeExtensionView.value.filter.value }
      : {}),
  }

  isRequestOngoing.value = true
  const response = await invoiceStore.fetchInvoices(data)
  const invoices = response.data.data
  filteredInvoiceCount.value = response.data.meta.total
  invoiceRowMetadata.value = await loadEntityListMetadata('invoice', invoices.map(toEntityRecord))
  isRequestOngoing.value = false

  return {
    data: invoices,
    pagination: {
      totalPages: response.data.meta.last_page,
      currentPage: page,
      totalCount: response.data.meta.total,
      limit: 10,
    },
  }
}

function setStatusFilter(val: { title: string }): void {
  if (activeTab.value === val.title) return
  activeTab.value = val.title

  switch (val.title) {
    case t('general.draft'):
      filters.status = 'DRAFT'
      break
    case t('general.sent'):
      filters.status = 'SENT'
      break
    case t('general.due'):
      filters.status = 'DUE'
      break
    default:
      filters.status = ''
      break
  }
}

function setFilters(): void {
  invoiceStore.$patch((state) => {
    state.selectedInvoices = []
    state.selectAllField = false
  })
  tableKey.value += 1
  refreshTable()
}

function clearFilter(): void {
  filters.customer_id = ''
  filters.status = ''
  filters.from_date = ''
  filters.to_date = ''
  filters.invoice_number = ''
  activeTab.value = t('general.all')
}

function removeMultipleInvoices(): void {
  dialogStore.openDialog({
    title: t('general.are_you_sure'),
    message: t('invoices.confirm_delete'),
    yesLabel: t('general.ok'),
    noLabel: t('general.cancel'),
    variant: 'danger',
    hideNoButton: false,
    size: 'lg',
  }).then(async (res: boolean) => {
    if (res) {
      const response = await invoiceStore.deleteMultipleInvoices()
      if (response.data.success) {
        refreshTable()
        invoiceStore.$patch((state) => {
          state.selectedInvoices = []
          state.selectAllField = false
        })
      }
    }
  })
}

function toggleFilter(): void {
  if (showFilters.value) {
    if (viewMode.value === 'one-time' || activeExtensionView.value?.filter) {
      clearFilter()
    } else {
      clearRecurringFilter()
    }
  }
  showFilters.value = !showFilters.value
}

function setActiveTab(val: string): void {
  const tabMap: Record<string, string> = {
    DRAFT: t('general.draft'),
    SENT: t('general.sent'),
    DUE: t('general.due'),
    COMPLETED: t('invoices.completed'),
    PAID: t('invoices.paid'),
    UNPAID: t('invoices.unpaid'),
    PARTIALLY_PAID: t('invoices.partially_paid'),
    VIEWED: t('invoices.viewed'),
  }
  activeTab.value = tabMap[val] ?? t('general.all')
}

// ----------------------------------------------------------------
// Recurring invoice state
// ----------------------------------------------------------------

const recurringTableRef = ref<{ refresh: () => void } | null>(null)
const isRecurringRequestOngoing = ref<boolean>(true)
const recurringActiveTab = ref<string>('recurring_invoices.all')

const recurringStatusList = ref<StatusOption[]>([
  { label: t('recurring_invoices.active'), value: 'ACTIVE' },
  { label: t('recurring_invoices.on_hold'), value: 'ON_HOLD' },
  { label: t('recurring_invoices.all'), value: 'ALL' },
])

interface RecurringInvoiceFilters {
  customer_id: string | number
  status: string
  from_date: string
  to_date: string
}

const recurringFilters = reactive<RecurringInvoiceFilters>({
  customer_id: '',
  status: '',
  from_date: '',
  to_date: '',
})

const showRecurringEmptyScreen = computed<boolean>(
  () =>
    !recurringInvoiceStore.totalRecurringInvoices &&
    !isRecurringRequestOngoing.value,
)

const recurringSelectField = computed<number[]>({
  get: () => recurringInvoiceStore.selectedRecurringInvoices,
  set: (value: number[]) => {
    recurringInvoiceStore.selectRecurringInvoice(value)
  },
})

const canRecurringEdit = computed<boolean>(() => {
  return userStore.hasAbilities(RECURRING_ABILITIES.EDIT)
})

const canRecurringView = computed<boolean>(() => {
  return userStore.hasAbilities(RECURRING_ABILITIES.VIEW)
})

const canRecurringDelete = computed<boolean>(() => {
  return userStore.hasAbilities(RECURRING_ABILITIES.DELETE)
})

const hasRecurringAtLeastOneAbility = computed<boolean>(() => {
  return canRecurringDelete.value || canRecurringEdit.value || canRecurringView.value
})

const recurringColumns = computed<TableColumn[]>(() => [
  {
    key: 'checkbox',
    thClass: 'extra',
    tdClass: 'font-medium text-heading',
    sortable: false,
  },
  {
    key: 'starts_at',
    label: t('recurring_invoices.starts_at'),
    thClass: 'extra',
    tdClass: 'font-medium',
    mobile: 'subtitle',
  },
  { key: 'customer', label: t('invoices.customer'), mobile: 'title' },
  {
    key: 'frequency',
    label: t('recurring_invoices.frequency.title'),
    mobile: 'subtitle',
  },
  { key: 'status', label: t('invoices.status'), mobile: 'badge' },
  {
    key: 'total',
    label: t('invoices.total'),
    align: 'end',
    mobile: 'trailing',
  },
  {
    key: 'actions',
    label: t('recurring_invoices.action'),
    tdClass: 'text-end text-sm font-medium',
    thClass: 'text-end',
    sortable: false,
    mobile: 'actions',
  },
])

function recurringInvoiceLink(row: { id?: number | string }): string {
  return `/admin/recurring-invoices/${row.id}/view`
}

debouncedWatch(recurringFilters, () => setRecurringFilters(), { debounce: 500 })

interface RecurringFetchResult {
  data: RecurringInvoice[]
  pagination: {
    totalPages: number
    currentPage: number
    totalCount: number
    limit: number
  }
}

async function fetchRecurringData({
  page,
  sort,
}: FetchParams): Promise<RecurringFetchResult> {
  const data = {
    customer_id: recurringFilters.customer_id
      ? Number(recurringFilters.customer_id)
      : undefined,
    status: recurringFilters.status || undefined,
    from_date: recurringFilters.from_date || undefined,
    to_date: recurringFilters.to_date || undefined,
    orderByField: sort.fieldName || 'created_at',
    orderBy: sort.order || 'desc',
    page,
  }

  isRecurringRequestOngoing.value = true
  const response = await recurringInvoiceStore.fetchRecurringInvoices(
    data as never,
  )
  isRecurringRequestOngoing.value = false

  return {
    data: response.data.data,
    pagination: {
      totalPages: response.data.meta.last_page,
      currentPage: page,
      totalCount: response.data.meta.total,
      limit: 10,
    },
  }
}

function getFrequencyLabel(frequencyFormat: string): string {
  const frequencyObj = recurringInvoiceStore.frequencies.find(
    (f) => f.value === frequencyFormat,
  )
  return frequencyObj ? frequencyObj.label : `CUSTOM: ${frequencyFormat}`
}

function refreshRecurringTable(): void {
  recurringTableRef.value?.refresh()
}

function setRecurringStatusFilter(val: { title: string }): void {
  if (recurringActiveTab.value === val.title) return
  recurringActiveTab.value = val.title

  switch (val.title) {
    case t('recurring_invoices.active'):
      recurringFilters.status = 'ACTIVE'
      break
    case t('recurring_invoices.on_hold'):
      recurringFilters.status = 'ON_HOLD'
      break
    default:
      recurringFilters.status = ''
      break
  }
}

function setRecurringFilters(): void {
  recurringInvoiceStore.$patch((state) => {
    state.selectedRecurringInvoices = []
    state.selectAllField = false
  })
  refreshRecurringTable()
}

function clearRecurringFilter(): void {
  recurringFilters.customer_id = ''
  recurringFilters.status = ''
  recurringFilters.from_date = ''
  recurringFilters.to_date = ''
  recurringActiveTab.value = t('recurring_invoices.all')
}

function clearRecurringStatusSearch(): void {
  recurringFilters.status = ''
  refreshRecurringTable()
}

function setRecurringActiveTab(val: string): void {
  const tabMap: Record<string, string> = {
    ACTIVE: t('recurring_invoices.active'),
    ON_HOLD: t('recurring_invoices.on_hold'),
    ALL: t('recurring_invoices.all'),
  }
  recurringActiveTab.value = tabMap[val] ?? t('recurring_invoices.all')
}

function removeMultipleRecurringInvoices(): void {
  dialogStore.openDialog({
    title: t('general.are_you_sure'),
    message: t('invoices.confirm_delete'),
    yesLabel: t('general.ok'),
    noLabel: t('general.cancel'),
    variant: 'danger',
    hideNoButton: false,
    size: 'lg',
  }).then(async (res: boolean) => {
    if (res) {
      const response =
        await recurringInvoiceStore.deleteMultipleRecurringInvoices()
      if (response.data.success) {
        refreshRecurringTable()
        recurringInvoiceStore.$patch((state) => {
          state.selectedRecurringInvoices = []
          state.selectAllField = false
        })
      }
    }
  })
}
</script>
