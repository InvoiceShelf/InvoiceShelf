import type { Component } from 'vue'
import type {
  ComponentExtensionContribution,
  EntityContext,
  EntityRecord,
  ExtensionEntity,
  InvoiceShelfExtensionApi as SdkInvoiceShelfExtensionApi,
} from '../../../vendor/invoiceshelf/modules/frontend/index'

export type {
  BootstrapCompletedEvent,
  CompanyChangeEvent,
  ComponentExtensionContribution,
  CreateActionContribution,
  EntityActionPlacement,
  EntityContext,
  EntityFormContext,
  EntityRecord,
  EntitySaveHookContribution,
  ExtensionContribution,
  ExtensionEntity,
  ExtensionVisibilityPredicate,
  InvoiceShelfExtensionEvents,
  PageChildContribution,
  PageContribution,
  PageRouteMeta,
  RichEditorContext,
  SettingsNavigationContribution,
  SettingsPageContribution,
} from '../../../vendor/invoiceshelf/modules/frontend/index'

export interface EntityListRowContext extends EntityContext {
  readonly placement: 'list'
  metadata(): Readonly<Record<string, unknown>>
}

export interface EntityListViewContribution {
  id: string
  entity: ExtensionEntity
  label: string
  icon: string
  component?: Component
  filter?: {
    key: string
    value: string
  }
  priority?: number
  visible?: () => boolean
}

export interface EntityListMetadataContribution {
  id: string
  entity: ExtensionEntity
  priority?: number
  visible?: () => boolean
  load(records: readonly EntityRecord[]): Promise<Record<number, Record<string, unknown>>>
}

export interface EntityListColumnContribution {
  id: string
  entity: ExtensionEntity
  key: string
  label: string
  component?: Component
  value?: (record: EntityRecord, metadata: Readonly<Record<string, unknown>>) => unknown
  sortable?: boolean
  priority?: number
  visible?: () => boolean
}

export interface EntityListFilterContribution {
  id: string
  entity: ExtensionEntity
  key: string
  label: string
  component: Component
  priority?: number
  visible?: () => boolean
}

export interface InvoiceShelfExtensionApi extends SdkInvoiceShelfExtensionApi {
  registerEntityListView(contribution: EntityListViewContribution): () => void
  registerEntityListRow(
    entity: ExtensionEntity,
    contribution: ComponentExtensionContribution,
  ): () => void
  registerEntityListMetadata(contribution: EntityListMetadataContribution): () => void
  registerEntityListColumn(contribution: EntityListColumnContribution): () => void
  registerEntityListFilter(contribution: EntityListFilterContribution): () => void
}
