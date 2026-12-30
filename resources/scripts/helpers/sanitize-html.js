import DOMPurify from 'dompurify'

/**
 * HTML that came from somewhere else (the marketplace, the update server),
 * safe to bind with v-html: no scripts, event handlers or javascript: links.
 */
export default function sanitizeHtml(html) {
  return html ? DOMPurify.sanitize(html) : ''
}
