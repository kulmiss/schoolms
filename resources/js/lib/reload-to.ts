/**
 * Leaves the app with a full page load (nothing kept in memory), e.g. when "log in as"
 * starts or ends. Its own module so tests can watch it.
 */
export function reloadTo(url: string): void {
  window.location.assign(url)
}
