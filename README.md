# Custom elements

The Custom Elements module provides the framework for rendering Drupal data
(entities, fields, ...) into custom elements markup. Custom elements can be
easily rendered by frontend components, e.g. via web components or various
Javascript frontend frameworks. This enables Drupal to render into high-level
theme components, while the actually rendering of the components is handled by
a frontend application (possibly in the browser).

The Custom Elements module provides
 * the API to build a (nested tree) of custom element objects, with associated
cache metadata
 * the API to serialize a tree of custom objects into markup or into
a JSON representation
 * the API for other modules to customize how data is rendered into custom
elements via Custom element processors

## Frontend rendering

Today's browsers provide [an API](https://html.spec.whatwg.org/multipage/custom-elements.html#custom-elements-autonomous-example)
for developers to define their own HTML elements, like
`<flag-icon country="nl"></flag-icon>`. Besides that, many frontend frameworks
render their components using the same, or similar custom elements syntax.
That way, we can render a custom element with [Web components](https://developer.mozilla.org/de/docs/Web/Web_Components) or suiting frontend
frameworks, like [Vue.js](https://vuejs.org/).

## Custom Element markup styles

Custom elements use "slots" for handling content distribution, i.e. for passing
nested content to an element. However, the concrete syntax used for handling
slots may differ by various frameworks. Thus, the module supports rendering to
different markup styles while it defaults to the Web component style syntax,
which is supported by Vue 2 as well (via its legacy slot syntax). In addition,
the module supports the more [recent Vue2 and Vue 3](https://vuejs.org/v2/guide/components-slots.html#Named-Slots-Shorthand)
syntax which can be enabled via config:

    drush config:set custom_elements.settings  markup_style vue-3

## Default rendering

The module comes with Custom element processors that try to implement
a reasonable default for content entities. These defaults can be further
customized with custom modules as suiting, as shown by the included
`custom_elements_thunder`example module.

By default, the module renders the data of all visible fields either as
attribute to the custom element tag, or as nested markup via a slot. The module
maps simple fields and their properties to attributes and falls back to
rendering more complex fields to regular markup, which gets added as slot to
the parent custom element.

Finally, the module supports rendering layouts implemented via the core
"Layout builder". It does so by rendering them into`<layout-section>` elements
and allows the contained blocks to render into custom elements markup.

## Custom element view modes

By default, the module does nothing unless an entity view-mode is prefixed
with `custom_elements. Every entity rendered with such a view mode is then
automatically processed via the module, what might be useful for progressively
decoupling parts of Drupal only. For that use case any Javascript libraries
needed for rendering the markup may be added to the custom_elements/main
library, which the module is attaching to custom element markup.

## Custom element displays

The default processor that renders a whole entity, makes use of "Custom element
displays". When the custom_elements_ui module is enabled, these can be
configured next to the "Manage display" option for Drupal's regular displays
for entity bundles / view modes. There are some subtleties in when/how these
displays are applied, when an entity is being rendered:

* If an entity is rendered by Drupal's standard pipeline (e.g. as part of a
  list of node teasers), custom elements only becomes active if Drupal's
  regular display for the specified (or default) view mode has the "Use Custom
  Element Display" option enabled.
  * Other ways of rendering entities (which include "Rendering complete pages"
    specified below) ignore this option and always activate custom elements.

* If custom elements is activated and uses the default entity processor, it
  ignores any custom element displays if Drupal's regular display has the "Use
  Layout Builder" option enabled. Instead, custom elements are built according
  to the configured layout.
  * Unlike Drupal's regular displays, custom element displays are still visible
    and available to be configured in this case, so they can be used by other
    non-default processors.

* When not using layout builder, custom elements renders a certain entity using
  a display specific to the entity type/bundle, similarly to Drupal's standard
  pipeline:
  * If a custom elements display is available/enabled for the specified view
    mode, then it is used.
  * Otherwise, if a 'default' custom elements display is enabled, then it is
    used.
  * Otherwise, Drupal's regular display (for the specified view mode or
    default) is taken as a basis: all enabled fields are rendered, with a
    processor being automatically selected for each field (i.e. like the "Auto"
    option in a custom elements display).

So, unlike regular displays, the 'default' custom elements display is not
always enabled.

Regular displays are used (i.e. the default custom element display is disabled)
by all Drupal installations that upgraded from v2, but any new entities/bundles
created after the upgrade will have an enabled default.

## Rendering complete pages

The [Lupus Custom Elements Renderer](https://www.drupal.org/project/lupus_ce_renderer)
modules switches Drupal's main content renderer to provide API responses using
custom elements markup or a custom elements json serialization for
complete pages.

## Credits

  - [drunomics GmbH](https://www.drupal.org/drunomics): Concept, Development, Maintenance
  - [Österreichischer Wirtschaftsverlag GmbH](https://www.drupal.org/%C3%B6sterreichischer-wirtschaftsverlag-gmbh): Initial sponsor of v1
