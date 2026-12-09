import { z } from 'zod'

// Zod tries `new Function()` to see if it may compile schemas. Our Content Security Policy
// forbids that (no eval), and Firefox reports every try as an error, so Zod is told not to try.
z.config({ jitless: true })
