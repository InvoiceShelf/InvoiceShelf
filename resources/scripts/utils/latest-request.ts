/**
 * A newer request supersedes an older one, even when the older request
 * finishes last. Each caller creates a separate request tracker.
 */
export function createLatestRequest(): () => () => boolean {
  let revision = 0

  return () => {
    const current = ++revision
    return () => current === revision
  }
}
