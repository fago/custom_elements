/**
 * @file
 * Loads the Nuxt app-loader script for component preview.
 *
 * Runs immediately in <head> (no Drupal behavior) so the Nuxt app starts
 * bootstrapping during HTML parsing, before footer JS loads.
 *
 * Sets window.__nuxtComponentPreviewFailed on error so the nuxt-preview
 * behavior can show per-component error messages.
 */

((drupalSettings) => {
  const baseUrl = drupalSettings?.customElementsNuxtPreview?.baseUrl;
  if (!baseUrl) {
    return;
  }

  const script = document.createElement('script');
  script.src = `${baseUrl}/nuxt-component-preview/app-loader.js`;
  script.setAttribute('data-cdn-url', baseUrl);
  script.setAttribute('data-build-assets-dir', '/_nuxt/');

  script.onerror = () => {
    window.__nuxtComponentPreviewFailed = true;
  };

  document.head.appendChild(script);
})(drupalSettings);
