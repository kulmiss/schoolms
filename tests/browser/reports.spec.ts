import { expect, fitsScreen, go, signIn, test } from './fixtures'

// Phase 8: ready-made reports (screen + files) and the owner's fraud alerts.

test('reports: the owner sees a report on screen and downloads it', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  await go(page, '/reports')
  await page.getByRole('combobox', { name: 'Choose a report' }).click()
  await page.getByRole('option', { name: 'Collected vs owed' }).click()
  await page.getByRole('button', { name: 'Show report' }).click()
  const result = page.getByRole('region', { name: 'Collected vs owed' })
  await expect(result.getByRole('row').last()).toContainText('Total')
  await fitsScreen(page)

  const download = page.waitForEvent('download')
  await page.getByRole('button', { name: 'CSV' }).click()
  expect((await download).suggestedFilename()).toBe('fees.collection.csv')
  expect(consoleErrors).toEqual([])
})

test('reports: a teacher has none; the fraud page is the owner’s', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.teacher1')
  await go(page, '/reports')
  await expect(page.getByText('No reports for you here yet.')).toBeVisible()
  await expect(page.getByRole('link', { name: 'Fraud alerts' })).toHaveCount(0)
  expect(consoleErrors).toEqual([])
})

test('fraud alerts: the owner sees alerts and the limits', async ({
  page,
  consoleErrors,
}) => {
  await signIn(page, 'demo.owner')
  await go(page, '/fraud')
  await expect(
    page.getByRole('heading', { name: 'Fraud alerts' })
  ).toBeVisible()
  await expect(
    page.getByLabel('Voided receipts by one person in one day')
  ).toHaveValue('3')
  await fitsScreen(page)
  expect(consoleErrors).toEqual([])
})
