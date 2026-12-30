<template>
  <BaseWizardStep
    :title="$t('wizard.install_language.title')"
    :description="$t('wizard.install_language.description')"
  >
    <div class="w-full">
      <div class="mb-6">
        <BaseInputGroup
          :label="$t('wizard.language')"
          :content-loading="isFetchingInitialData"
          required
        >
          <BaseMultiselect
            v-model="currentLanguage"
            :content-loading="isFetchingInitialData"
            :options="languages"
            label="name"
            value-prop="code"
            :placeholder="$t('settings.preferences.select_language')"
            class="w-full"
            track-by="name"
            :searchable="true"
            @change="changeLanguage"
          />
        </BaseInputGroup>
      </div>

      <div class="mb-6">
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
        v-show="!isFetchingInitialData"
        :loading="isChangingLanguage || isSaving"
        :disabled="isChangingLanguage || isSaving"
        @click="next"
      >
        {{ $t('wizard.continue') }}
        <template #left="slotProps">
          <BaseIcon name="ArrowRightIcon" :class="slotProps.class" />
        </template>
      </BaseButton>

    </div>
  </BaseWizardStep>
</template>

<script setup>
import { ref, onMounted, watch } from 'vue'
import { useInstallationStore } from '@/scripts/admin/stores/installation.js'
import Ls from '@/scripts/services/ls.js'
import http from '@/scripts/http'
import { handleError } from '@/scripts/helpers/error-handling'
import { useI18n } from 'vue-i18n'

const emit = defineEmits(['next'])
const { t } = useI18n()

let isFetchingInitialData = ref(false)
let isSaving = ref(false)
let isChangingLanguage = ref(false)
let languages = ref([])
let currentLanguage = 'en'
let tokenError = ref('')
let installationToken = ref(Ls.get('installation.token') || '')

watch(installationToken, (token) => {
  tokenError.value = ''
  Ls.set('installation.token', token.trim())
})

const installationStore = useInstallationStore()

onMounted(() => {
  getLanguages()
})

async function getLanguages() {
  isFetchingInitialData.value = true

  const res = await installationStore.fetchInstallationLanguages()

  languages.value = res.data.languages

  isFetchingInitialData.value = false
}


async function next() {
  isSaving.value = true

  try {
    // A wrong token would only come out at the database step, where there is no
    // field to correct it.
    await http.post('/api/v1/installation/token')
    emit('next')
  } catch (err) {
    if (err.response?.status === 403) {
      tokenError.value = t('wizard.installation_token_invalid')
    } else {
      handleError(err)
    }
  } finally {
    isSaving.value = false
  }
}

async function changeLanguage(event) {
  if (!event) return

  isChangingLanguage.value = true

  try {
    // Dynamically load the selected language
    await window.loadLanguage(event)
    currentLanguage.value = event
  } catch (error) {
    console.error('Failed to change language:', error)
  } finally {
    isChangingLanguage.value = false
  }
}
</script>
