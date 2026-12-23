/** Date Yoma Depagra pages and the Campaign pages for the same date. */
export const DATE_TO_CAMPAIGN: Record<string, string[]> = {
  dYD1Kislev: ['cyd_1kislev'],
  dyd14Kislev: ['cyd_14kislev'],
  dyd19Kislev: ['cyd_1920kislev'],
  dYD5Teves: ['cyd_5teves'],
  dyd24Teves: ['cyd_24teves'],
  dyd10Shevat: ['cyd_10shvat', 'cyd_10shvat-2'],
  dyd22Shevat: ['cyd_22shvat'],
  dyd9Adar: ['cyd_9adar'],
  dyd27Adar: ['cyd_27adar'],
  dyd11Nissan: ['cyd_11nissan'],
  dyd2Iyar: ['cyd_2iyar'],
  dyd28Sivan: ['cyd_28sivan'],
  dyd18Elul: ['cyd_18elul'],
  dyd20Cheshvan: ['cyd_20cheshvan'],
};

export function counterparts(key: string): string[] {
  if (DATE_TO_CAMPAIGN[key]) return DATE_TO_CAMPAIGN[key];
  for (const [date, campaign] of Object.entries(DATE_TO_CAMPAIGN)) {
    if (campaign.includes(key)) {
      return [date];
    }
  }
  return [];
}
