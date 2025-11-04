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

      // Load the Nuxt app loader script only once globally.
      once('nuxt-preview-app-loader', 'head').forEach(() => {
        const script = document.createElement('script');
        script.src = `${settings.customElementsNuxtPreview.baseUrl}/nuxt-component-preview/app-loader.js`;

        // Handle script loading errors.
        script.onerror = () => {
          console.error('Failed to load Nuxt preview script from:', script.src);
          window.__nuxtComponentPreviewLoadFailed = true;
        };

        document.head.appendChild(script);
      });

      // Helper function that handles both sync and async cases, with timeout.
      const onNuxtComponentPreviewReady = (
        callback,
        errorCallback,
        timeout = 5000,
      ) => {
        if (window.__nuxtComponentPreviewLoadFailed) {
          errorCallback();
          return;
        }

        if (window.__nuxtComponentPreviewApp) {
          callback(window.__nuxtComponentPreviewApp);
          return;
        }

        let timeoutId;
        const handleReady = (event) => {
          clearTimeout(timeoutId);
          callback(event.detail.nuxtApp);
        };

        window.addEventListener('nuxt-component-preview:ready', handleReady, {
          once: true,
        });

        // Set timeout to show error if app doesn't load.
        timeoutId = setTimeout(() => {
          window.removeEventListener(
            'nuxt-component-preview:ready',
            handleReady,
          );
          errorCallback();
        }, timeout);
      };

      // Initialize containers. Nested components will be handled by
      // re-attaching behaviors after rendering.
      once('nuxt-preview', '.nuxt-preview-container', context).forEach(
        (container) => {
          const showError = () => {
            const errorTitle = Drupal.t('Preview Error:');
            const errorMessage = Drupal.t(
              'Unable to load preview scripts from the Nuxt server.',
            );
            const errorHint = Drupal.t(
              'Make sure the Nuxt server is running and accessible at @url',
              {
                '@url': settings.customElementsNuxtPreview.baseUrl,
              },
            );

            container.innerHTML = `
              <div style="padding: 1rem; background-color: #fef2f2; border: 1px solid #fecaca; border-radius: 0.25rem; color: #991b1b;">
                <strong>${errorTitle}</strong> ${errorMessage}
                <br>
                <small>${errorHint}</small>
              </div>
            `;
          };

          onNuxtComponentPreviewReady(async (nuxtApp) => {
            await nuxtApp.$previewComponent(
              container.dataset.componentName,
              JSON.parse(container.dataset.componentProps || '{}'),
              JSON.parse(container.dataset.componentSlots || '{}'),
              `#${container.id}`,
            );

            // Wait for DOM updates and innerHTML parsing. Add 50ms buffer to make sure things are updated in the DOM.
            await new Promise((resolve) => {
              requestAnimationFrame(() =>
                requestAnimationFrame(() => resolve()),
              );
            });
            await new Promise((resolve) => {
              setTimeout(() => resolve(), 50);
            });

            // Re-attach Drupal behaviors to process nested containers.
            Drupal.attachBehaviors(context);
          }, showError);
        },
      );
    },
  };
})(Drupal, drupalSettings, once);
