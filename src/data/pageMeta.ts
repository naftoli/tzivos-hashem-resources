import type { BranchId } from '@/types';
import meta from '@/data/static/pageMeta.json';

/**
 * Small, always-bundled page metadata (see scripts/genPageMeta.mjs). This is the
 * part of the old `pageRegistry` that App/ContentPage need *synchronously* — a
 * page's branch, whether it exists, and its altcrumb branch — split out from the
 * ~4.3 MB of page HTML so routing resolves without pulling in every page body.
 * The bodies themselves load on demand via `loadPageHtml` (src/data/pageBodies.ts).
 */
interface PageMeta {
  branch: Record<string, string>;
  altCrumb: Record<string, string>;
}

const META = meta as PageMeta;

/** pageId -> the branch its content bundle lives under (home/date/campaign/…). */
export const pageBranch = META.branch;

/**
 * pageId -> the `data-branch` of its `<template class="altcrumb">`, for the ~121
 * date-branch "issue" pages also reachable from Campaign. Ported from the old
 * `pageRegistry`'s one-time regex pass, now precomputed at build time so it stays
 * available without loading the (lazy) date bundle.
 */
export const altCrumbBranch = META.altCrumb;

/**
 * A weekly Hachayol feature page added later in the admin (Upload Full Hachayols), e.g. `i682orders`.
 * It is not in the built-in pages; its HTML comes from the admin, and it lives under Date like the others.
 */
export const NEW_ISSUE_PAGE = /^i\d{3,4}(orders|rebbe|niggun|frames|squad|roots|mivtzoim)$/;

/** A campaign or sub-campaign added in Library. Its HTML comes from the admin, under Campaign. */
export const STAFF_CAMPAIGN_PAGE = /^camp_[a-z0-9]+$/;

/** A topic card added in Library. Its HTML comes from the admin. */
export const STAFF_TOPIC_PAGE = /^topic_[a-z0-9]+$/;

/** A category or subcategory added in Library or on a page. Its HTML comes from the admin. */
export const STAFF_CATEGORY_PAGE = /^cat_[a-z0-9]+$/;

/** One sicha added under Hiskashrus · Sichos. Its HTML comes from the admin. */
export const STAFF_SICHA_PAGE = /^sicha_[a-z0-9]+$/;

/** A site page added in the admin. Its HTML comes from the admin. */
export const STAFF_SITE_PAGE = /^page_[a-z0-9]+$/;

/** A box added from a card grid. Its HTML comes from the admin, including boxes nested inside it. */
export const STAFF_BOX_PAGE = /^box_[a-z0-9]+$/;

export function isStaffPage(id: string): boolean {
  return STAFF_CAMPAIGN_PAGE.test(id) || STAFF_TOPIC_PAGE.test(id) || STAFF_CATEGORY_PAGE.test(id) || STAFF_SICHA_PAGE.test(id) || STAFF_SITE_PAGE.test(id) || STAFF_BOX_PAGE.test(id);
}

/** Whether `id` is a known content page (i.e. renderable by ContentPage). */
export function hasPage(id: string): boolean {
  return Object.prototype.hasOwnProperty.call(pageBranch, id) || NEW_ISSUE_PAGE.test(id) || isStaffPage(id);
}

/** A page's branch as a typed `BranchId`, falling back to 'home'. */
export function branchOfPage(id: string): BranchId {
  if (STAFF_CAMPAIGN_PAGE.test(id) || STAFF_SICHA_PAGE.test(id)) return 'campaign';
  return (pageBranch[id] ?? (NEW_ISSUE_PAGE.test(id) ? 'date' : 'home')) as BranchId;
}
