import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'
import { compileTemplate, parse } from '@vue/compiler-sfc'
import * as Vue from 'vue'
import { invoiceEditPdfUrl } from '../../resources/scripts/features/company/invoices/pdf-url.ts'

const filename = new URL('../../resources/scripts/features/company/invoices/views/InvoiceCreateView.vue', import.meta.url)
const { descriptor } = parse(readFileSync(filename, 'utf8'))

// Compile the actual action fragments from the invoice editor, without mounting
// the rest of the form or making network requests.
function findElement(node, predicate) {
  if (predicate(node)) return node
  for (const child of node.children ?? []) {
    const found = findElement(child, predicate)
    if (found) return found
  }
}

function compileAction(predicate) {
  const node = findElement(descriptor.template.ast, predicate)
  assert.ok(node)
  const result = compileTemplate({
    source: node.loc.source,
    filename: filename.pathname,
    id: 'invoice-edit-pdf',
    compilerOptions: { mode: 'function' },
  })
  assert.deepEqual(result.errors, [])
  return new Function('Vue', result.code)({ ...Vue, resolveComponent: (name) => name })
}

const desktop = compileAction((node) => node.tag === 'router-link' && node.loc.source.includes('general.view_pdf'))
const mobile = compileAction((node) => node.tag === 'DocumentFormActionBar')

for (const [label, { routeName, hash, expectedUrl }] of Object.entries({
  'new invoice': { routeName: 'invoices.create', hash: undefined, expectedUrl: null },
  'recurring invoice edit': { routeName: 'recurring-invoices.edit', hash: undefined, expectedUrl: null },
  'regular invoice edit': { routeName: 'invoices.edit', hash: 'abc123', expectedUrl: '/invoices/pdf/abc123' },
  'invoice edit before loading': { routeName: 'invoices.edit', hash: undefined, expectedUrl: null },
  'recurring invoice edit with stale invoice hash': { routeName: 'recurring-invoices.edit', hash: 'abc123', expectedUrl: null },
})) {
  test(`${label}: both action layouts use a usable PDF URL`, () => {
    const invoicePdfUrl = invoiceEditPdfUrl(routeName, hash)
    assert.equal(invoicePdfUrl, expectedUrl)
    const context = {
      isEdit: routeName.endsWith('.edit'),
      invoicePdfUrl,
      invoiceStore: { newInvoice: { unique_hash: hash }, getTotal: 0 },
      isRecurring: label.includes('recurring'),
      isSaving: false,
      isLoadingContent: false,
      $t: (key) => key,
    }
    const desktopAction = desktop(context, [])
    const mobileAction = mobile(context, [])
    assert.equal(mobileAction.props['pdf-url'], expectedUrl)
    if (expectedUrl === null) {
      assert.equal(desktopAction.type, Vue.Comment)
    } else {
      assert.equal(desktopAction.props.to, expectedUrl)
    }
  })
}
