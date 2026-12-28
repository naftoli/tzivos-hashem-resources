/** Library routes: sichos, sichos-b1, sichos-y001, and the levels in between. */
export const SICHOS_PAGE = /^sichos(?:-[a-z0-9-]+)?$/;

export function isSichosPage(id: string): boolean {
  return SICHOS_PAGE.test(id);
}
