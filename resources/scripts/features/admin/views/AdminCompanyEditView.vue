<template>
  <BasePage v-if="!isLoading">
    <BasePageHeader :title="pageTitle">
      <BaseBreadcrumb>
        <BaseBreadcrumbItem :title="$t('general.home')" to="dashboard" />
        <BaseBreadcrumbItem
          :title="$t('administration.companies.title')"
          to="/admin/administration/companies"
        />
        <BaseBreadcrumbItem :title="pageTitle" to="#" active />
      </BaseBreadcrumb>
    </BasePageHeader>

    <form @submit.prevent="submitForm">
      <BaseCard class="mt-6">
        <BaseInputGrid class="mt-5">
          <BaseInputGroup
            :label="$t('administration.companies.company_name')"
            :error="v$.name.$error && v$.name.$errors[0].$message"
            required
          >
            <BaseInput
              v-model="formData.name"
              :invalid="v$.name.$error"
              @blur="v$.name.$touch()"
            />
          </BaseInputGroup>

          <BaseInputGroup
            :label="$t('administration.companies.owner')"
            :help-text="$t('administration.companies.owner_hint')"
            :error="v$.owner_id.$error && v$.owner_id.$errors[0].$message"
            required
          >
            <BaseMultiselect
              v-model="formData.owner_id"
              label="name"
              :invalid="v$.owner_id.$error"
              :options="searchUsers"
              value-prop="id"
              :can-deselect="false"
              :can-clear="false"
              searchable
              :filter-results="false"
              :min-chars="0"
              :resolve-on-load="true"
              :delay="300"
              object
              track-by="name"
              @select="onOwnerSelect"
            />
          </BaseInputGroup>

          <BaseInputGroup
            v-if="isCreate"
            :label="$t('wizard.currency')"
            :help-text="$t('wizard.currency_set_alert')"
            :error="v$.currency.$error && v$.currency.$errors[0].$message"
            required
          >
            <BaseMultiselect
              v-model="formData.currency"
              label="name"
              :invalid="v$.currency.$error"
              :options="globalStore.currencies"
              value-prop="id"
              :can-deselect="false"
              :can-clear="false"
              searchable
              track-by="name"
              :placeholder="$t('settings.currencies.select_currency')"
            />
          </BaseInputGroup>

          <BaseInputGroup :label="$t('settings.company_info.tax_id')">
            <BaseInput v-model="formData.tax_id" type="text" />
          </BaseInputGroup>

          <BaseInputGroup :label="$t('settings.company_info.vat_id')">
            <BaseInput v-model="formData.vat_id" type="text" />
          </BaseInputGroup>
        </BaseInputGrid>

        <BaseDivider class="my-6" />

        <h3 class="text-lg font-medium text-heading mb-4">
          {{ $t('administration.companies.address') }}
        </h3>

        <BaseInputGrid>
          <BaseInputGroup :label="$t('settings.company_info.phone')">
            <BaseInput v-model="formData.address.phone" />
          </BaseInputGroup>

          <BaseInputGroup :label="$t('settings.company_info.country')">
            <BaseMultiselect
              v-model="formData.address.country_id"
              label="name"
              :options="globalStore.countries"
              value-prop="id"
              :can-deselect="true"
              :can-clear="false"
              searchable
              track-by="name"
            />
          </BaseInputGroup>

          <BaseInputGroup :label="$t('settings.company_info.state')">
            <BaseInput v-model="formData.address.state" type="text" />
          </BaseInputGroup>

          <BaseInputGroup :label="$t('settings.company_info.city')">
            <BaseInput v-model="formData.address.city" type="text" />
          </BaseInputGroup>

          <BaseInputGroup :label="$t('settings.company_info.zip')">
            <BaseInput v-model="formData.address.zip" />
          </BaseInputGroup>

          <BaseInputGroup :label="$t('settings.company_info.address')">
            <BaseTextarea
              v-model="formData.address.address_street_1"
              rows="2"
            />
          </BaseInputGroup>
        </BaseInputGrid>

        <BaseButton
          :loading="isSaving"
          :disabled="isSaving"
          type="submit"
          class="mt-6"
        >
          <template #left="slotProps">
            <BaseIcon
              v-if="!isSaving"
              :class="slotProps.class"
              name="ArrowDownOnSquareIcon"
            />
          </template>
          {{ $t('general.save') }}
        </BaseButton>
      </BaseCard>
    </form>
  </BasePage>

  <BaseGlobalLoader v-else />
</template>

<script setup lang="ts">
import { reactive, ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { required, requiredIf, helpers } from '@vuelidate/validators'
import { useVuelidate } from '@vuelidate/core'
import { useGlobalStore } from '../../../stores/global.store'
import { useUserStore } from '../../../stores/user.store'
import { useNotificationStore } from '../../../stores/notification.store'
import { handleApiError } from '../../../utils/error-handling'
import { useAdminStore } from '../stores/admin.store'
import type { CompanyData } from '../stores/admin.store'
import { client } from '../../../api/client'
import { API } from '../../../api/endpoints'

/**
 * Creates a company for any user, or edits one. The chosen owner becomes a
 * member with the owner role, so they can open the company right away.
 */
interface OwnerOption {
  id: number
  name: string
  email: string
}

interface CompanyFormData {
  name: string
  owner_id: OwnerOption | null
  currency: number | null
  vat_id: string
  tax_id: string
  address: {
    address_street_1: string
    address_street_2: string
    country_id: number | null
    state: string
    city: string
    phone: string
    zip: string
  }
}

const route = useRoute()
const router = useRouter()
const globalStore = useGlobalStore()
const adminStore = useAdminStore()
const userStore = useUserStore()
const notificationStore = useNotificationStore()
const { t } = useI18n()

const isCreate = computed<boolean>(() => route.name === 'admin.companies.create')
const pageTitle = computed<string>(() =>
  isCreate.value
    ? t('administration.companies.new_company')
    : t('administration.companies.edit_company')
)

const isLoading = ref<boolean>(true)
const isSaving = ref<boolean>(false)

const formData = reactive<CompanyFormData>({
  name: '',
  owner_id: null,
  currency: null,
  vat_id: '',
  tax_id: '',
  address: {
    address_street_1: '',
    address_street_2: '',
    country_id: null,
    state: '',
    city: '',
    phone: '',
    zip: '',
  },
})

const rules = computed(() => ({
  name: {
    required: helpers.withMessage(t('validation.required'), required),
  },
  owner_id: {
    required: helpers.withMessage(t('validation.required'), required),
  },
  currency: {
    required: helpers.withMessage(t('validation.required'), requiredIf(isCreate)),
  },
}))

const v$ = useVuelidate(
  rules,
  computed(() => formData)
)

onMounted(async () => {
  await globalStore.fetchCountries()

  if (isCreate.value) {
    await globalStore.fetchCurrencies()

    if (userStore.currentUser) {
      formData.owner_id = ownerOption(userStore.currentUser)
    }

    isLoading.value = false
    return
  }

  const response = await adminStore.fetchCompany(route.params.id as string)
  const company = response.data

  formData.name = company.name
  formData.vat_id = company.vat_id ?? ''
  formData.tax_id = company.tax_id ?? ''

  if (company.owner) {
    formData.owner_id = ownerOption(company.owner)
  }

  if (company.address) {
    formData.address.address_street_1 = company.address.address_street_1 ?? ''
    formData.address.address_street_2 = company.address.address_street_2 ?? ''
    formData.address.country_id = company.address.country_id
    formData.address.state = company.address.state ?? ''
    formData.address.city = company.address.city ?? ''
    formData.address.phone = company.address.phone ?? ''
    formData.address.zip = company.address.zip ?? ''
  }

  isLoading.value = false
})

function ownerOption(user: { id: number; name: string; email: string }): OwnerOption {
  return { id: user.id, name: `${user.name} (${user.email})`, email: user.email }
}

// Every user of the installation: the general search covers only the active
// company's members, and Administration has no active company.
async function searchUsers(query: string): Promise<OwnerOption[]> {
  const { data } = await client.get(API.SUPER_ADMIN_USERS, {
    params: { search: query ?? '', limit: 50 },
  })

  return (data.data as Array<{ id: number; name: string; email: string }>).map(ownerOption)
}

function onOwnerSelect(option: OwnerOption): void {
  formData.owner_id = option
}

async function submitForm(): Promise<void> {
  v$.value.$touch()

  if (v$.value.$invalid) {
    return
  }

  isSaving.value = true

  const data: CompanyData = {
    name: formData.name,
    owner_id: formData.owner_id?.id ?? 0,
    vat_id: formData.vat_id,
    tax_id: formData.tax_id,
    address: formData.address,
  }

  try {
    if (isCreate.value) {
      await adminStore.createCompany({ ...data, currency: formData.currency ?? 0 })
    } else {
      await adminStore.updateCompany(route.params.id as string, data)
    }

    // The company switcher lists the companies the signed-in user belongs to
    await globalStore.bootstrap({ adminMode: true })
    router.push({ name: 'admin.companies.index' })
  } catch (err: unknown) {
    notificationStore.showNotification({ type: 'error', message: handleApiError(err).message })
  } finally {
    isSaving.value = false
  }
}
</script>
