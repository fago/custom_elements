/**
 * @file
 * Nuxt preview provider behavior.
 *
 * Integrates with the NuxtPreviewProvider PHP plugin to render
 * custom elements using the Nuxt component-preview module.
 */

((Drupal, drupalSettings, once) => {
  Drupal.behaviors.customElementsNuxtPreview = {
    attach(context, settings) {
      if (!settings.customElementsNuxtPreview?.baseUrl) {
        console.error('Nuxt preview baseUrl not configured');
        return;
      }

      // Load the Nuxt app loader script only once.
      once('nuxt-preview-app-loader', 'head', context).forEach(() => {
        const script = document.createElement('script');
        script.src = `${settings.customElementsNuxtPreview.baseUrl}/nuxt-component-preview/app-loader.js`;
        document.head.appendChild(script);
      });

      once('nuxt-preview', '.nuxt-preview-container', context).forEach(
        (container) => {
          // Helper function that handles both sync and async cases.
          const onNuxtComponentPreviewReady = (callback) =>
            window.__nuxtComponentPreviewApp
              ? callback(window.__nuxtComponentPreviewApp)
              : window.addEventListener(
                  'nuxt-component-preview:ready',
                  (event) => callback(event.detail.nuxtApp),
                  { once: true },
                );

          // Use the helper to render the component.
          onNuxtComponentPreviewReady((nuxtApp) => {
            nuxtApp.$previewComponent(
              container.dataset.componentName,
              JSON.parse(container.dataset.componentData || '{}'),
              `#${container.id}`,
            );
          });
        },
      );
    },
  };
})(Drupal, drupalSettings, once);
