<template>
  <BaseWizardStep
    :title="$t('wizard.install_language.title')"
    :description="$t('wizard.install_language.description')"
    step-container-class="w-full"
  >
    <form @submit.prevent="next">
      <BaseInputGroup
        :label="$t('wizard.language')"
        :error="v$.language.$error ? String(v$.language.$errors[0]?.$message) : undefined"
        :content-loading="isFetchingInitialData"
        required
      >
        <BaseMultiselect
          v-model="formData.language"
          :content-loading="isFetchingInitialData"
          :options="languages"
          label="name"
          value-prop="code"
          :placeholder="$t('settings.preferences.select_language')"
          track-by="name"
          :searchable="true"
          :invalid="v$.language.$error"
          class="w-full"
          @change="onLanguageChange"
        />
      </BaseInputGroup>

      <div class="mt-6">
        <BaseInputGroup
          :label="$t('wizard.installation_token')"
          :help-text="$t('wizard.installation_token_desc')"
          :error="tokenError"
          required
        >
          <BaseInput
            v-model.trim="installationToken"
            type="password"
            name="installation_token"
            autocomplete="off"
            :invalid="Boolean(tokenError)"
          />
        </BaseInputGroup>
      </div>

      <BaseButton
        type="submit"
        :loading="isSaving"
        :disabled="isSaving || isFetchingInitialData"
        class="mt-8"
      >
        {{ $t('wizard.continue') }}
        <template #right="slotProps">
          <BaseIcon name="ArrowRightIcon" :class="slotProps.class" />
        </template>
      </BaseButton>
    </form>
  </BaseWizardStep>
</template>

<script setup lang="ts">
import { ref, reactive, computed, onMounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { required, helpers } from '@vuelidate/validators'
import useVuelidate from '@vuelidate/core'
import { LS_KEYS } from '@/scripts/config/constants'
import * as localStore from '@/scripts/utils/local-storage'
import { installClient } from '../../../api/install-client'
import { useInstallationFeedback } from '../use-installation-feedback'

interface LanguageOption {
  code: string
  name: string
}

const router = useRouter()
const { t } = useI18n()
const { showRequestError } = useInstallationFeedback()

/**
 * The Language step runs BEFORE the Database step, so we can't persist the
 * choice to the `settings` table — there is no database yet. Instead we
 * store it in localStorage. InvoiceShelf::start() reads this on app boot
 * (see resources/scripts/InvoiceShelf.ts) and pre-loads the matching locale,
 * so the language survives page reloads through the rest of the wizard.
 *
 * The user-facing language preference is persisted to the DB later by
 * PreferencesView (the final step) via the existing /api/v1/me/settings
 * and /api/v1/company/settings endpoints — no separate backend call here.
 */
const STORAGE_KEY = 'install_language'

const isFetchingInitialData = ref<boolean>(true)
const isSaving = ref<boolean>(false)
const languages = ref<LanguageOption[]>([])

const tokenError = ref('')
const installationToken = ref(localStore.get<string>(LS_KEYS.INSTALLATION_TOKEN) ?? '')

// Not on the input event: that one arrives before the new value does.
watch(installationToken, (token) => {
  tokenError.value = ''
  localStore.set(LS_KEYS.INSTALLATION_TOKEN, token.trim())
})

const formData = reactive<{ language: string }>({
  language: localStorage.getItem(STORAGE_KEY) ?? 'en',
})

const rules = computed(() => ({
  language: {
    required: helpers.withMessage(t('validation.required'), required),
  },
}))

const v$ = useVuelidate(rules, formData)

onMounted(async () => {
  try {
    const { data } = await installClient.get('/api/v1/installation/languages')
    languages.value = data?.languages ?? []
  } catch (error: unknown) {
    showRequestError(error)
  } finally {
    isFetchingInitialData.value = false
  }
})

/**
 * Switch the UI language as soon as the user picks one — they shouldn't have
 * to click Continue to see the wizard re-render in their preferred locale.
 * Falls back silently if the locale loader hasn't been registered yet.
 */
async function onLanguageChange(code: string): Promise<void> {
  if (!code) return
  if (typeof window.loadLanguage === 'function') {
    await window.loadLanguage(code)
  }
}

function isRefusedToken(error: unknown): boolean {
  return (error as { response?: { status?: number } })?.response?.status === 403
}

async function next(): Promise<void> {
  v$.value.$touch()
  if (v$.value.$invalid) return

  isSaving.value = true
  try {
    // Persist the choice client-side so a page reload mid-wizard doesn't
    // lose the language. The DB doesn't exist yet at this step.
    localStorage.setItem(STORAGE_KEY, formData.language)
    // A wrong token would only come out at the database step, where there is
    // no field to correct it.
    await installClient.post('/api/v1/installation/token')
    await router.push({ name: 'installation.requirements' })
  } catch (error: unknown) {
    if (!isRefusedToken(error)) {
      showRequestError(error)
      return
    }

    tokenError.value = t('wizard.installation_token_invalid')
  } finally {
    isSaving.value = false
  }
}
</script>
