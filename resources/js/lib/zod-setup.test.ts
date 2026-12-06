import { z } from 'zod'
import { expect, it } from 'vitest'
import './zod-setup'

it('tells Zod never to try eval (our Content Security Policy forbids it)', () => {
  expect(z.config().jitless).toBe(true)
})
