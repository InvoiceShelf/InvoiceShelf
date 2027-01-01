<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { email, helpers, minLength, required } from '@vuelidate/validators'
import { useVuelidate } from '@vuelidate/core'
import { useMemberStore } from '../store'
import { useCompanyStore } from '@/scripts/stores/company.store'
import { useUserStore } from '@/scripts/stores/user.store'
import type { Role } from '@/scripts/types/domain/role'

interface MemberEditForm {
  name: string
  email: string
  phone: string
  password: string
}

interface CompanyOption {
  id: number
  name: string
}

const route = useRoute()
const router = useRouter()
const memberStore = useMemberStore()
const companyStore = useCompanyStore()
const userStore = useUserStore()
const { t } = useI18n()

const isLoading = ref<boolean>(true)
const isSaving = ref<boolean>(false)
const memberId = ref<number | null>(null)
const roles = ref<Role[]>([])
const managedCompanies = ref<CompanyOption[]>([])
const selectedCompanies = ref<CompanyOption[]>([])
const companyRoles = reactive<Record<number, string | null>>({})
const sharedOutsideManagedCompanies = ref<boolean>(false)

const form = reactive<MemberEditForm>({
  name: '',
  email: '',
  phone: '',
  password: '',
})

const rules = computed(() => ({
  name: {
    required: helpers.withMessage(t('validation.required'), required),
  },
  email: {
    required: helpers.withMessage(t('validation.required'), required),
    email: helpers.withMessage(t('validation.email_incorrect'), email),
  },
  password: {
    minLength: helpers.withMessage(
      t('validation.password_min_length', { count: 8 }),
      minLength(8),
    ),
  },
}))

const v$ = useVuelidate(
  rules,
  computed(() => form),
)

const hasValidCompanyRoles = computed<boolean>(() => {
  if (selectedCompanies.value.length === 0) {
    return false
  }
  return selectedCompanies.value.every((company) =>
    Boolean(companyRoles[company.id]),
  )
})

onMounted(async () => {
  const id = Number(route.params.id)
  memberId.value = id

  const [loadedRoles, user] = await Promise.all([
    memberStore.fetchRoles(),
    memberStore.fetchUser(id),
  ])
  roles.value = loadedRoles

  form.name = user.name
  form.email = user.email
  form.phone = user.phone ?? ''
  form.password = ''

  const currentUserId = userStore.currentUser?.id
  const ownedFromStore = companyStore.companies
    .filter(
      (company) =>
        currentUserId !== undefined && company.owner_id === currentUserId,
    )
    .map((company) => ({ id: company.id, name: company.name }))

  if (
    ownedFromStore.length === 0 &&
    companyStore.selectedCompany &&
    (currentUserId === undefined ||
      companyStore.selectedCompany.owner_id === currentUserId)
  ) {
    ownedFromStore.push({
      id: companyStore.selectedCompany.id,
      name: companyStore.selectedCompany.name,
    })
  }

  const ownedIds = new Set(ownedFromStore.map((company) => company.id))
  const userCompanies = user.companies ?? []

  for (const company of userCompanies) {
    if (
      currentUserId !== undefined &&
      company.owner_id === currentUserId &&
      !ownedIds.has(company.id)
    ) {
      ownedIds.add(company.id)
      ownedFromStore.push({ id: company.id, name: company.name })
    }
  }

  managedCompanies.value = ownedFromStore
  sharedOutsideManagedCompanies.value = userCompanies.some(
    (company) => !ownedIds.has(company.id),
  )

  const initialSelected: CompanyOption[] = []
  for (const company of userCompanies) {
    if (ownedIds.has(company.id)) {
      initialSelected.push({ id: company.id, name: company.name })
      companyRoles[company.id] =
        user.roles?.find((role) => role.scope === company.id)?.name ?? null
    }
  }

  if (
    initialSelected.length === 0 &&
    companyStore.selectedCompany &&
    ownedIds.has(companyStore.selectedCompany.id)
  ) {
    initialSelected.push({
      id: companyStore.selectedCompany.id,
      name: companyStore.selectedCompany.name,
    })
  }

  selectedCompanies.value = initialSelected
  isLoading.value = false
})

async function submitForm(): Promise<void> {
  v$.value.$touch()
  if (
    v$.value.$invalid ||
    memberId.value === null ||
    !hasValidCompanyRoles.value
  ) {
    return
  }

  isSaving.value = true
  try {
    await memberStore.updateUser({
      id: memberId.value,
      name: form.name,
      email: form.email,
      phone: form.phone || null,
      ...(form.password ? { password: form.password } : {}),
      companies: selectedCompanies.value.map((company) => ({
        id: company.id,
        role: companyRoles[company.id] ?? undefined,
      })),
    })

    await router.push({ name: 'members.index' })
  } catch {
    // Error notification is handled by memberStore
  } finally {
    isSaving.value = false
  }
}
</script>

<template>
  <BasePage v-if="!isLoading">
    <BasePageHeader :title="$t('members.edit_member')">
      <BaseBreadcrumb>
        <BaseBreadcrumbItem :title="$t('general.home')" to="/admin/dashboard" />
        <BaseBreadcrumbItem
          :title="$t('members.title', 2)"
          to="/admin/members"
        />
        <BaseBreadcrumbItem :title="$t('members.edit_member')" to="#" active />
      </BaseBreadcrumb>
    </BasePageHeader>

    <form @submit.prevent="submitForm">
      <BaseCard class="mt-6">
        <BaseInputGrid class="mt-5">
          <BaseInputGroup
            :label="$t('members.name')"
            :error="v$.name.$error && v$.name.$errors[0]?.$message"
            required
          >
            <BaseInput
              v-model="form.name"
              :invalid="v$.name.$error"
              @blur="v$.name.$touch()"
            />
          </BaseInputGroup>

          <BaseInputGroup
            :label="$t('members.email')"
            :error="v$.email.$error && v$.email.$errors[0]?.$message"
            required
          >
            <BaseInput
              v-model="form.email"
              type="email"
              :disabled="sharedOutsideManagedCompanies"
              :invalid="v$.email.$error"
              @blur="v$.email.$touch()"
            />
          </BaseInputGroup>

          <BaseInputGroup :label="$t('members.phone')">
            <BaseInput v-model="form.phone" type="text" />
          </BaseInputGroup>

          <BaseInputGroup
            :label="$t('members.password')"
            :error="v$.password.$error && v$.password.$errors[0]?.$message"
          >
            <BaseInput
              v-model="form.password"
              type="password"
              revealable
              autocomplete="new-password"
              :disabled="sharedOutsideManagedCompanies"
              :invalid="v$.password.$error"
              @blur="v$.password.$touch()"
            />
          </BaseInputGroup>

          <BaseInputGroup
            v-if="managedCompanies.length > 1"
            :label="$t('members.companies')"
            required
          >
            <BaseMultiselect
              v-model="selectedCompanies"
              :options="managedCompanies"
              mode="tags"
              label="name"
              value-prop="id"
              track-by="name"
              :object="true"
              :searchable="true"
            />
          </BaseInputGroup>

          <BaseInputGroup
            v-for="company in selectedCompanies"
            :key="company.id"
            :label="
              managedCompanies.length > 1
                ? $t('members.select_company_role', { company: company.name })
                : $t('members.role')
            "
            required
          >
            <BaseMultiselect
              v-model="companyRoles[company.id]"
              :options="roles"
              label="title"
              value-prop="name"
              track-by="title"
              :searchable="true"
            />
          </BaseInputGroup>
        </BaseInputGrid>

        <BaseButton
          :loading="isSaving"
          :disabled="isSaving || !hasValidCompanyRoles"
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
          {{ $t('members.update_member') }}
        </BaseButton>
      </BaseCard>
    </form>
  </BasePage>

  <BaseGlobalLoader v-else />
</template>
