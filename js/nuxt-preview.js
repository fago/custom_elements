/**
 * @file
 * Nuxt preview provider behavior.
 *
 * Integrates with the NuxtPreviewProvider PHP plugin to render
 * custom elements using the Nuxt component-preview module.
 *
 * The app-loader script is loaded in <head> by nuxt-app-loader.js. This
 * behavior waits for the Nuxt app to be ready, then renders components.
 */

((Drupal, once) => {
  const NUXT_READY_TIMEOUT = 10000;

  Drupal.behaviors.customElementsNuxtPreview = {
    attach(context, settings) {
      if (!settings.customElementsNuxtPreview?.baseUrl) {
        return;
      }

      const waitForNuxtApp = (onSuccess, onError) => {
        if (window.__nuxtComponentPreviewFailed) {
          onError();
          return;
        }

        if (window.__nuxtComponentPreviewApp) {
          onSuccess(window.__nuxtComponentPreviewApp);
          return;
        }

        // Set a timeout in case Nuxt never initializes.
        const timeout = setTimeout(() => {
          if (!window.__nuxtComponentPreviewApp) {
            onError();
          }
        }, NUXT_READY_TIMEOUT);

        window.addEventListener(
          'nuxt-component-preview:ready',
          (event) => {
            clearTimeout(timeout);
            onSuccess(event.detail.nuxtApp);
          },
          { once: true },
        );
      };

      once('nuxt-preview', '.nuxt-preview-container', context).forEach(
        (container) => {
          const showError = () => {
            container.innerHTML = `
            <div style="padding: 1rem; background-color: #fef2f2; border: 1px solid #fecaca; border-radius: 0.25rem; color: #991b1b;">
              <strong>${Drupal.t('Preview Error:')}</strong> ${Drupal.t('Unable to load preview scripts from the Nuxt server.')}
              <br>
              <small>${Drupal.t('Make sure the Nuxt server is running and accessible at @url', { '@url': settings.customElementsNuxtPreview.baseUrl })}</small>
            </div>
          `;
          };

          waitForNuxtApp(async (nuxtApp) => {
            try {
              // Extract slot containers (DOM elements) - only direct children
              const slotContainers = {};
              Array.from(container.children).forEach((child) => {
                if (child.dataset.slot) {
                  slotContainers[child.dataset.slot] = child;
                }
              });

              // Pass DOM elements as slots (not HTML strings)
              await nuxtApp.$previewComponent(
                container.dataset.componentName,
                JSON.parse(container.dataset.componentProps || '{}'),
                slotContainers,
                `#${container.id}`,
              );

              // Remove hydration hold template after rendering. On fast
              // loads (prod), add a short delay to ensure the browser has
              // painted before the iframe swap. On slower loads (dev), the
              // browser has already had time to paint.
              const removeHold = () => {
                if (
                  container.nextElementSibling?.matches(
                    'template[data-ce-hydration-hold]',
                  )
                ) {
                  container.nextElementSibling.remove();
                }
              };
              if (performance.now() < 500) {
                setTimeout(removeHold, 30);
              } else {
                removeHold();
              }
            } catch (error) {
              console.error('Component rendering failed:', error);
              showError();
            }
          }, showError);
        },
      );
    },
  };
})(Drupal, once);
