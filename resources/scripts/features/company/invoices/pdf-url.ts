export function invoiceEditPdfUrl(routeName: unknown, uniqueHash?: string | null): string | null {
  // Recurring invoices are templates; only generated invoices have a PDF.
  return routeName === 'invoices.edit' && uniqueHash ? `/invoices/pdf/${uniqueHash}` : null
}
