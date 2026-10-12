<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * SVG icon library for RankBix SEO.
 *
 * All icons drawn on a 16x16 grid, 1.5px stroke, round caps/joins.
 * currentColor inheritance means they match any button or text colour.
 */
class RankBixSEO_Icons {

    private static array $icons = [

        // --- Meta-box tabs ---

        // SEO: magnifying glass with a small trend spark inside
        'seo' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="6.5" cy="6.5" r="4.5"/><line x1="10.1" y1="10.1" x2="14" y2="14"/><polyline points="4.5,7.5 5.8,5.5 7.2,6.7 8.5,5"/></svg>',

        // Keywords: document with text lines of unequal length
        'keywords' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 2h7l3 3v9H3z"/><polyline points="10,2 10,5 13,5"/><line x1="5" y1="8" x2="11" y2="8"/><line x1="5" y1="10.5" x2="9" y2="10.5"/><line x1="5" y1="13" x2="10" y2="13"/></svg>',

        // AI Meta: four-pointed sparkle star
        'ai' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16"><path fill="currentColor" d="M8 1s.85 3.8 2.2 5.2C11.55 7.6 15 8 15 8s-3.45.4-4.8 1.8C8.85 11.2 8 15 8 15s-.85-3.8-2.2-5.2C4.45 8.4 1 8 1 8s3.45-.4 4.8-1.8C7.15 4.8 8 1 8 1z" opacity=".95"/><circle fill="currentColor" cx="3" cy="3.5" r="1.1"/><circle fill="currentColor" cx="13" cy="12.5" r=".85"/></svg>',

        // FAQ Schema: speech bubble with question mark inside
        'faq' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M2 2h12v9H9l-3 3v-3H2z"/><path d="M6.5 5.5a1.5 1.5 0 0 1 3 0c0 1-1.5 1.5-1.5 2.5" stroke-width="1.4"/><circle cx="8" cy="9.8" r=".6" fill="currentColor" stroke="none"/></svg>',

        // Social Preview: three share-graph nodes with connecting lines
        'social' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="13" cy="3.5" r="2"/><circle cx="3" cy="8" r="2"/><circle cx="13" cy="12.5" r="2"/><line x1="4.9" y1="7" x2="11.1" y2="4.5"/><line x1="4.9" y1="9" x2="11.1" y2="11.5"/></svg>',

        // Schema: hexagon with inner circle and spokes
        'schema' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M8 1.5L13.9 5v6L8 14.5 2.1 11V5z"/><circle cx="8" cy="8" r="2"/><line x1="8" y1="1.5" x2="8" y2="6"/><line x1="8" y1="10" x2="8" y2="14.5"/><line x1="2.1" y1="5" x2="6.3" y2="7"/><line x1="9.7" y1="9" x2="13.9" y2="11"/><line x1="13.9" y1="5" x2="9.7" y2="7"/><line x1="6.3" y1="9" x2="2.1" y2="11"/></svg>',

        // Advanced: two horizontal slider controls
        'advanced' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><line x1="2" y1="5" x2="14" y2="5"/><line x1="2" y1="11" x2="14" y2="11"/><circle cx="5.5" cy="5" r="2" fill="white" stroke="currentColor" stroke-width="1.5"/><circle cx="10.5" cy="11" r="2" fill="white" stroke="currentColor" stroke-width="1.5"/></svg>',

        // Readability: paragraph lines with a small wave on the last
        'readability' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><line x1="2" y1="4" x2="14" y2="4"/><line x1="2" y1="7" x2="11" y2="7"/><line x1="2" y1="10" x2="14" y2="10"/><line x1="2" y1="13" x2="7" y2="13"/><polyline points="9,12 10.5,10.5 12,12 13.5,10.5" stroke-width="1.3"/></svg>',

        // --- Settings page tabs ---

        // General: four rounded squares (dashboard grid)
        'general' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="2" width="5" height="5" rx="1.5"/><rect x="9" y="2" width="5" height="5" rx="1.5"/><rect x="2" y="9" width="5" height="5" rx="1.5"/><rect x="9" y="9" width="5" height="5" rx="1.5"/></svg>',

        // Social settings: classic share icon
        'social-settings' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="13" cy="3" r="2"/><circle cx="3" cy="8" r="2"/><circle cx="13" cy="13" r="2"/><line x1="4.9" y1="7.1" x2="11.1" y2="3.9"/><line x1="4.9" y1="8.9" x2="11.1" y2="12.1"/></svg>',

        // Sitemap: branching tree structure
        'sitemap' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="5.5" y="1" width="5" height="3" rx="1"/><rect x="1" y="12" width="4" height="3" rx="1"/><rect x="6" y="12" width="4" height="3" rx="1"/><rect x="11" y="12" width="4" height="3" rx="1"/><line x1="8" y1="4" x2="8" y2="8"/><line x1="3" y1="8" x2="13" y2="8"/><line x1="3" y1="8" x2="3" y2="12"/><line x1="8" y1="8" x2="8" y2="12"/><line x1="13" y1="8" x2="13" y2="12"/></svg>',

        // Advanced settings: code angle brackets </> with slash
        'advanced-settings' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="5,4 1,8 5,12"/><polyline points="11,4 15,8 11,12"/><line x1="9.5" y1="2" x2="6.5" y2="14"/></svg>',

        // Local Business: location pin with circle
        'local' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M8 1C5.5 1 3.5 3 3.5 5.5c0 3.5 4.5 9.5 4.5 9.5s4.5-6 4.5-9.5C12.5 3 10.5 1 8 1z"/><circle cx="8" cy="5.5" r="1.8"/></svg>',

        // --- Top navigation ---

        // Dashboard: simple house outline
        'dashboard' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M1 7L8 1.5 15 7"/><polyline points="3,6 3,14.5 6.5,14.5 6.5,10 9.5,10 9.5,14.5 13,14.5 13,6"/></svg>',

        // Settings nav: cog wheel
        'settings' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="8" cy="8" r="2.5"/><path d="M8 1.5V3M8 13V14.5M1.5 8H3M13 8h1.5M3.4 3.4l1.1 1.1M11.5 11.5l1.1 1.1M3.4 12.6l1.1-1.1M11.5 4.5l1.1-1.1"/></svg>',
        'license'  => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="6" cy="9" r="3.5"/><path d="M8.5 6.5L14 1"/><path d="M12 3l1 1"/><path d="M13.5 4.5l1 1"/></svg>',
        'docs'     => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 2h7l3 3v9H3z"/><polyline points="10,2 10,5 13,5"/><line x1="5" y1="7" x2="11" y2="7"/><line x1="5" y1="9.5" x2="11" y2="9.5"/><line x1="5" y1="12" x2="9" y2="12"/></svg>',

        // Redirections: curved arrow routing
        'redirections' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12C2 9 5 6 8 6H14"/><polyline points="11,3 14,6 11,9"/></svg>',

        // Sitemap nav (same as sitemap tab)
        'sitemap-nav' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="5.5" y="1" width="5" height="3" rx="1"/><rect x="1" y="12" width="4" height="3" rx="1"/><rect x="6" y="12" width="4" height="3" rx="1"/><rect x="11" y="12" width="4" height="3" rx="1"/><line x1="8" y1="4" x2="8" y2="8"/><line x1="3" y1="8" x2="13" y2="8"/><line x1="3" y1="8" x2="3" y2="12"/><line x1="8" y1="8" x2="8" y2="12"/><line x1="13" y1="8" x2="13" y2="12"/></svg>',

        // --- Dashboard coverage / freshness stat icons ---

        // Meta description: document with highlighted description line
        'meta-desc' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 2h7l3 3v9H3z"/><polyline points="10,2 10,5 13,5"/><line x1="5" y1="7.5" x2="11" y2="7.5"/><line x1="5" y1="10" x2="11" y2="10"/><line x1="5" y1="12.5" x2="8.5" y2="12.5"/></svg>',

        // Keyword coverage: target / bullseye
        'keyword-cov' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="8" cy="8" r="6.5"/><circle cx="8" cy="8" r="3.5"/><circle cx="8" cy="8" r="1" fill="currentColor" stroke="none"/></svg>',

        // Stale content: clock face
        'stale' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="8" cy="8" r="6.5"/><polyline points="8,4.5 8,8 10.5,9.5"/></svg>',

        // --- Dashboard status icons ---

        'check' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="2,8.5 6,12.5 14,4.5"/></svg>',

        'cross' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="4" y1="4" x2="12" y2="12"/><line x1="12" y1="4" x2="4" y2="12"/></svg>',

        'bulk' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><line x1="2" y1="4.5" x2="10" y2="4.5"/><line x1="2" y1="8" x2="10" y2="8"/><line x1="2" y1="11.5" x2="7.5" y2="11.5"/><path d="M11.5 10 L15 10 L11.5 14.5 H8.5 V11.5 Z"/><line x1="11.8" y1="11.8" x2="14" y2="10.5"/></svg>',

        // Content Manager nav icon: stacked pages (multiple content pieces)
        'content-manager' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="4.5" y="1.5" width="9" height="11" rx="1.5"/><rect x="2" y="4" width="9" height="10" rx="1.5"/><line x1="4.5" y1="7.5" x2="9" y2="7.5"/><line x1="4.5" y1="10" x2="7.5" y2="10"/></svg>',

        'import' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M2 10V13.5H14V10"/><line x1="8" y1="1.5" x2="8" y2="9.5"/><polyline points="5,7 8,10.5 11,7"/></svg>',

        '404' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M6.5 9.5A4 4 0 1 1 9.5 6.5"/><line x1="4.8" y1="11.2" x2="2" y2="14"/><line x1="8" y1="4" x2="8" y2="2"/><line x1="12" y1="8" x2="14" y2="8"/><line x1="11.2" y1="4.8" x2="12.7" y2="3.3"/></svg>',

        'image' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="1.5" y="2.5" width="13" height="11" rx="1.5"/><polyline points="1.5,10 5,6.5 8,9 10.5,6 14.5,10"/><circle cx="5.5" cy="5.5" r="1.2"/></svg>',

        // --- Feature cards ---

        'copy' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="5" width="8" height="9" rx="1.5"/><path d="M3 11V3.5A1.5 1.5 0 0 1 4.5 2H11"/></svg>',

        'breadcrumbs' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="2" cy="8" r="1.5" fill="currentColor" stroke="none"/><polyline points="4.5,5.5 7,8 4.5,10.5"/><circle cx="9" cy="8" r="1.5" fill="currentColor" stroke="none"/><polyline points="11.5,5.5 14,8 11.5,10.5"/></svg>',

        'indexnow' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="10,1 5.5,9 10,9 6,15"/></svg>',

        'broken-link' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="1.5" y="5.5" width="5" height="5" rx="2.5"/><rect x="9.5" y="5.5" width="5" height="5" rx="2.5"/><line x1="6.5" y1="8" x2="9.5" y2="8" stroke-dasharray="1.5 1.5"/></svg>',

        'toc' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><line x1="2" y1="4" x2="10" y2="4"/><line x1="5" y1="7" x2="14" y2="7"/><line x1="5" y1="10" x2="14" y2="10"/><line x1="2" y1="13" x2="10" y2="13"/></svg>',

        'robots' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="6" width="9" height="7.5" rx="1.5"/><line x1="8" y1="3" x2="8" y2="6"/><circle cx="8" cy="2.5" r="1" fill="currentColor" stroke="none"/><circle cx="6" cy="9.5" r="1" fill="currentColor" stroke="none"/><circle cx="10" cy="9.5" r="1" fill="currentColor" stroke="none"/><line x1="5.5" y1="11.5" x2="10.5" y2="11.5"/></svg>',

        'gsc' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="9.5" width="3" height="4.5" rx="0.5"/><rect x="6.5" y="6" width="3" height="8" rx="0.5"/><rect x="11" y="2.5" width="3" height="11.5" rx="0.5"/></svg>',

        'seo-score' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M2.5 12A6 6 0 0 1 13.5 12"/><line x1="8" y1="12" x2="11.5" y2="6.5"/><circle cx="8" cy="12" r="1.3" fill="currentColor" stroke="none"/></svg>',

        'audit' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9 2H3v12h10V6z"/><polyline points="9,2 9,6 13,6"/><polyline points="5,9.5 6.5,11 9.5,8"/></svg>',

        'video' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3.5" width="10" height="9" rx="1.5"/><polyline points="11,6.5 15,4.5 15,11.5 11,9.5"/></svg>',

        'woocommerce' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M1.5 2.5H3.5L5.5 10H13L14.5 5H5"/><circle cx="7" cy="13.5" r="1.3"/><circle cx="12" cy="13.5" r="1.3"/></svg>',

        'white-label' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M2 4.5h8L13.5 8 10 11.5H2z"/><circle cx="4.5" cy="8" r="1.3"/></svg>',

        'header-footer' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="1.5" y="1.5" width="13" height="3" rx="1"/><rect x="1.5" y="11.5" width="13" height="3" rx="1"/><line x1="4.5" y1="7" x2="2.5" y2="9" stroke-width="1.4"/><line x1="4.5" y1="9" x2="2.5" y2="7" stroke-width="1.4"/><line x1="6" y1="6.5" x2="10" y2="9.5" stroke-width="1.4"/><line x1="11.5" y1="7" x2="13.5" y2="9" stroke-width="1.4"/><line x1="11.5" y1="9" x2="13.5" y2="7" stroke-width="1.4"/></svg>',

        'role-manager' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M8 1.5L2 4.5V8.5C2 12 8 14.5 8 14.5S14 12 14 8.5V4.5z"/><circle cx="8" cy="7" r="2"/><path d="M4.5 13a4 4 0 0 1 7 0"/></svg>',

        'reports' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 2h7l3 3v9H3z"/><polyline points="10,2 10,5 13,5"/><rect x="5" y="9.5" width="1.5" height="3"/><rect x="7.25" y="7.5" width="1.5" height="5"/><rect x="9.5" y="8.5" width="1.5" height="4"/></svg>',

        'ping' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="8" cy="8" r="1.5"/><path d="M5 11a4.2 4.2 0 0 1 0-6"/><path d="M11 5a4.2 4.2 0 0 1 0 6"/><path d="M3 13a7.5 7.5 0 0 1 0-10"/><path d="M13 3a7.5 7.5 0 0 1 0 10"/></svg>',

        'modules' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="1.5" y="1.5" width="5" height="5" rx="1"/><rect x="9.5" y="1.5" width="5" height="5" rx="1"/><rect x="1.5" y="9.5" width="5" height="5" rx="1"/><rect x="9.5" y="9.5" width="5" height="5" rx="1"/></svg>',

        // --- GSC device icons ---
        'mobile'  => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="1" width="8" height="14" rx="1.5"/><line x1="6.5" y1="13" x2="9.5" y2="13"/></svg>',
        'desktop' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="2" width="14" height="9.5" rx="1"/><line x1="5.5" y1="14" x2="10.5" y2="14"/><line x1="8" y1="11.5" x2="8" y2="14"/></svg>',
        'tablet'  => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="2.5" y="1" width="11" height="14" rx="1.5"/><circle cx="8" cy="13" r="0.75" fill="currentColor" stroke="none"/></svg>',

        // --- GSC opportunity card icons ---
        'near-rank'    => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="6.5" cy="6.5" r="4.5"/><line x1="10.1" y1="10.1" x2="14" y2="14"/></svg>',
        'low-ctr'      => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 2l10 6.5-4.5 1-1 4.5z"/></svg>',
        'traffic-drop' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="1,4 5,9 9,6 15,13"/><polyline points="10,13 15,13 15,8"/></svg>',
        'top-growth'   => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="1,12 5,7 9,10 15,3"/><polyline points="10,3 15,3 15,8"/></svg>',

        // --- Inline directional arrows ---
        'arrow-up'   => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="13" x2="8" y2="3"/><polyline points="4,7 8,3 12,7"/></svg>',
        'arrow-down' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="3" x2="8" y2="13"/><polyline points="4,9 8,13 12,9"/></svg>',

        // --- GSC connected status ---
        'connected' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="8" cy="8" r="6.5"/><polyline points="5,8.5 7,10.5 11,6"/></svg>',

        // --- Cookie / consent ---
        'cookie' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="8" cy="8" r="6.5"/><circle cx="5.5" cy="6" r="0.6" fill="currentColor" stroke="none"/><circle cx="9.5" cy="5" r="0.6" fill="currentColor" stroke="none"/><circle cx="6.5" cy="10" r="0.6" fill="currentColor" stroke="none"/><circle cx="10.5" cy="9.5" r="0.6" fill="currentColor" stroke="none"/></svg>',
        // --- Warning / caution triangle ---
        'warning' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M8 1.5L14.5 13.5H1.5z"/><line x1="8" y1="6" x2="8" y2="9.5"/><circle cx="8" cy="11.5" r="0.6" fill="currentColor" stroke="none"/></svg>',
    ];

    public static function get( string $name, string $class = '', int $size = 0 ): string {
        $svg   = self::$icons[ $name ] ?? self::$icons['seo'];
        $attrs = '';
        if ( $class ) {
            $attrs .= ' class="' . esc_attr( $class ) . '"';
        }
        if ( $size > 0 ) {
            $attrs .= ' width="' . $size . '" height="' . $size . '"';
        }
        if ( $attrs ) {
            $svg = str_replace( '<svg ', '<svg' . $attrs . ' ', $svg );
        }
        return $svg;
    }

    public static function tab( string $icon_key, string $label ): string {
        return self::get( $icon_key, 'rankbix-seo-tab-icon' ) . '<span>' . esc_html( $label ) . '</span>';
    }

    public static function menu_icon(): string {
        $svg = '<svg version="1.2" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" width="28" height="28">
	<defs>
		<image width="24" height="24" id="img1" href="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIxNSIgdmlld0JveD0iMCAwIDc5NCA5NDEiIHJvbGU9ImltZyIgYXJpYS1sYWJlbD0iUmFua2JpeCBhZG1pbiBtZW51IGljb24iPgogIDxwYXRoIGZpbGw9IiNmZmZmZmYiIGZpbGwtcnVsZT0iZXZlbm9kZCIgZD0iTSAyMDIuMCA3MTkuMCBMIDE0OC4wIDc2My4wIEwgMTMxLjAgNzgxLjAgTCAxMTUuMCA4MDQuMCBMIDEwMy4wIDgyOC4wIEwgOTQuMCA4NTkuMCBMIDkyLjAgODczLjAgTCA5Mi4wIDkyMC4wIEwgMjAyLjAgOTIwLjAgWiBNIDM0NS4wIDU5OS4wIEwgMjM0LjAgNjkyLjAgTCAyMzUuMCA5MjAuMCBMIDM0NS4wIDkyMC4wIFogTSA0ODguMCA0NzAuMCBMIDM3Ny4wIDU3My4wIEwgMzc3LjAgOTIwLjAgTCA0ODguMCA5MjAuMCBaIE0gMjAuMCAyMC4wIEwgMjMuMCA4ODMuMCBMIDY1LjAgNzcxLjAgTCAxNjYuMCA2NjQuMCBMIDE2Ny4wIDE2NC4wIEwgNDA5LjAgMTY1LjAgTCA0NTMuMCAxODguMCBMIDQ3Ny4wIDIzMy4wIEwgNDY2LjAgMjg0LjAgTCA0MjQuMCAzMTkuMCBMIDIyOC4wIDMyNC4wIEwgMjI4LjAgNjEwLjAgTCA0MDkuMCA0NTQuMCBMIDU3OC4wIDI3Ny4wIEwgNTMwLjAgMjM1LjAgTCA2NzcuMCAxOTguMCBMIDY2OS4wIDM1MC4wIEwgNjI1LjAgMzExLjAgTCA1MDguMCA0NDYuMCBMIDU5MS4wIDUxMi4wIEwgNjMyLjAgNjExLjAgTCA2MjkuMCA2NjUuMCBMIDYwNi4wIDcyMS4wIEwgNTY2LjAgNzY0LjAgTCA1MjEuMCA3ODQuMCBMIDUyMS4wIDkyMC4wIEwgNTkzLjAgOTAyLjAgTCA2NjAuMCA4NjQuMCBMIDczOC4wIDc3NS4wIEwgNzczLjAgNjUzLjAgTCA3NTQuMCA1NDEuMCBMIDY4Ny4wIDQ0Ny4wIEwgNzM4LjAgMzcxLjAgTCA3NjAuMCAyODYuMCBMIDc1Mi4wIDIwNS4wIEwgNzE0LjAgMTI4LjAgTCA2MzMuMCA1OS4wIEwgNTI2LjAgMjUuMCBaIi8+Cjwvc3ZnPgo="/>
	</defs>
	<style>
	</style>
	<use id="main-menu-icon" href="#img1" transform="matrix(1,0,0,1,7,7)"/>
</svg>';
        return 'data:image/svg+xml;base64,' . base64_encode( $svg );
    }
}
