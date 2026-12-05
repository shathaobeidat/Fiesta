/*
 * Remembers, for the current visit only, that the visitor has already seen the homepage hero.
 * Kept in memory on purpose (not localStorage/sessionStorage): moving around inside the site keeps
 * it, so coming back to the homepage opens at the end of the hero (the market street) instead of
 * replaying the walk; leaving the site or reloading the page starts a new visit and plays it again.
 */
export const heroMemory = { seen: false }
