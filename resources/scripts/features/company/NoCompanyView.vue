<script setup lang="ts">
import { useUserStore } from '@/scripts/stores/user.store'

const userStore = useUserStore()
</script>

<template>
  <div class="flex h-full items-center justify-center p-6">
    <div class="text-center">
      <h2 class="text-xl font-semibold text-heading">
        {{ $t('general.no_company_title') }}
      </h2>
      <template v-if="userStore.currentUser?.is_super_admin">
        <p class="mt-2 text-muted">
          {{ $t('general.no_company_super_admin') }}
        </p>
        <BaseButton
          class="mt-6"
          @click="$router.push({ name: 'admin.companies.create' })"
        >
          <template #left="slotProps">
            <BaseIcon name="PlusIcon" :class="slotProps.class" aria-hidden="true" />
          </template>
          {{ $t('administration.companies.new_company') }}
        </BaseButton>
      </template>
      <p v-else class="mt-2 text-muted">
        {{ $t('general.no_company_member') }}
      </p>
    </div>
  </div>
</template>
