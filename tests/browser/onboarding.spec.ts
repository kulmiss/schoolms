import { expect, fitsScreen, signIn, test } from './fixtures'

// Phase 9: "Getting started" and the guided tour, for a teacher.
// The tour can run more than once (each browser project), so it is opened from the menu.

test('onboarding: getting started list and the guided tour', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.teacher1')
  const card = page.locator('[aria-labelledby="getting-started-title"]')
  await expect(
    card.getByRole('heading', { name: 'Getting started' })
  ).toBeVisible()
  // The demo teacher has already taken attendance: that step is ticked from real data.
  await expect(
    card.getByText('Take attendance for the first time')
  ).toHaveClass(/line-through/)
  await fitsScreen(page)

  await page.getByRole('button', { name: 'Halima Noor', exact: true }).click()
  await expect(
    page.getByRole('menuitem', { name: 'Help centre' })
  ).toHaveAttribute('href', '/help')
  await page.getByRole('menuitem', { name: 'Take the tour' }).click()

  const tour = page.getByRole('dialog')
  await expect(tour).toContainText('Step 1 of')
  await fitsScreen(page)
  while (await tour.getByRole('button', { name: 'Next' }).isVisible()) {
    await tour.getByRole('button', { name: 'Next' }).click()
  }
  await expect(tour).toContainText('Your menu and help')
  await tour.getByRole('button', { name: 'Finish' }).click()
  await expect(tour).toBeHidden()
  await expect(card.getByText('Take the 1-minute tour')).toHaveClass(
    /line-through/
  )
  expect(consoleErrors).toEqual([])
})
