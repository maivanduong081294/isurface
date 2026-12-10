(function (angular, window) {
  'use strict';
  if (!angular) return;
  var app = angular.module('uxBuilder');
  function length(value) {
    value = value == null ? '' : String(value).trim();
    return /^(?:\d+(?:\.\d*)?|\.\d+)$/.test(value) ? value + 'rem' : value;
  }
  app.filter('silverCssValue', function () { return length; });

  // Box Shadow group (commons/box-shadow.php) in the preview templates, as
  // silver_builder_box_shadow_style() prints it:
  // {{ shortcode.options | silverBoxShadow : shortcode.$id : '> .col-inner' }}
  var shadowLevels = {
    '1': '0 1px 3px -2px rgba(0,0,0,.12), 0 1px 2px rgba(0,0,0,.24)',
    '2': '0 3px 6px -4px rgba(0,0,0,.16), 0 3px 6px rgba(0,0,0,.23)',
    '3': '0 10px 20px rgba(0,0,0,.19), 0 6px 6px rgba(0,0,0,.22)',
    '4': '0 14px 28px rgba(0,0,0,.25), 0 10px 10px rgba(0,0,0,.1)',
    '5': '0 30px 40px 0 rgba(0,0,0,.2)',
    'none': 'none'
  };
  // p = prefix of the custom fields: 'shadow' or 'shadowHover' (other defaults).
  function shadowValue(level, o, p) {
    level = level == null ? '' : String(level);
    if (shadowLevels[level]) return shadowLevels[level];
    if (level !== 'custom') return '';
    function px(value, fallback) {
      var number = value === '' || value == null || isNaN(value) ? fallback : Number(value);
      return number ? number + 'px' : '0';
    }
    p = p === 'shadowHover' ? p : 'shadow';
    var d = p === 'shadowHover' ? [0, 14, 28, 0, 'rgba(0,0,0,0.2)'] : [0, 8, 24, 0, 'rgba(0,0,0,0.15)'];
    var color = String(o[p + 'Color'] || '').trim();
    if (!/^(#[0-9a-f]{3,8}|(rgba?|hsla?)\([\d\s.,%\/]+\)|var\(--[\w-]+\))$/i.test(color)) color = d[4];
    return (o[p + 'Inset'] === 'true' ? 'inset ' : '') + px(o[p + 'X'], d[0]) + ' ' + px(o[p + 'Y'], d[1]) + ' ' +
      px(o[p + 'Blur'], d[2]) + ' ' + px(o[p + 'Spread'], d[3]) + ' ' + color;
  }
  // CSS of the Box Shadow group; base = the element's selector (#id).
  function shadowCss(o, base, selector, hoverSelector) {
    if (!o || !base) return '';
    var shadow = shadowValue(o.shadow, o);
    var hover = shadowValue(o.shadowHover, o, 'shadowHover');
    var overflow = /^(visible|hidden|clip|auto)$/.test(o.boxOverflow || '') ? o.boxOverflow : '';
    selector = selector || '';
    var target = base + (selector ? ' ' + selector : '');
    if (!shadow && !hover) return overflow ? target + '{overflow:' + overflow + '}' : '';
    var hovered = hoverSelector ? base + ' ' + hoverSelector : base + ':hover' + (selector ? ' ' + selector : '');
    var css = target + '{' + (shadow ? 'box-shadow:' + shadow + ';' : '') + (overflow ? 'overflow:' + overflow + ';' : '') + 'transition:box-shadow .3s}';
    if (hover) css += hovered + '{box-shadow:' + hover + '}';
    return css;
  }
  app.filter('silverBoxShadow', function () {
    return function (o, id, selector, hoverSelector) {
      return id ? shadowCss(o, '#' + id, selector, hoverSelector) : '';
    };
  });

  // Preview of the elements whose shadow PHP adds after the render
  // (silver_builder_box_shadow_tags()): the same parts, on the root element
  // of their builder template, through a style tag of the preview document.
  var shadowTags = {
    ux_banner: '', col_grid: '> .col-inner', text_box: '.text-box-content', map: '',
    message_box: '', tabgroup: '> .tab-panels', ux_menu: '', ux_hotspot: 'a', accordion: ''
  };
  var shadowKeys = ['shadow', 'shadowX', 'shadowY', 'shadowBlur', 'shadowSpread', 'shadowColor', 'shadowInset', 'shadowHover', 'shadowHoverX', 'shadowHoverY', 'shadowHoverBlur', 'shadowHoverSpread', 'shadowHoverColor', 'shadowHoverInset', 'boxOverflow'];
  function applyShadow(shortcode) {
    if (!shortcode || !shortcode.$element || !shortcode.options || !(shortcode.tag in shadowTags)) return;
    var root = shortcode.$element.filter(function () {
      return this.nodeType === 1 && !/^(STYLE|SCRIPT)$/.test(this.tagName);
    }).first();
    if (!root.length) return;
    var key = 'silver-shadow-' + shortcode.$id;
    root.attr('data-silver-shadow', key);
    var doc = root[0].ownerDocument;
    var style = doc.getElementById(key);
    var css = shadowCss(shortcode.options, '[data-silver-shadow="' + key + '"]', shadowTags[shortcode.tag]);
    if (!css) { if (style) style.parentNode.removeChild(style); return; }
    if (!style) {
      style = doc.createElement('style');
      style.id = key;
      (doc.head || doc.documentElement).appendChild(style);
    }
    style.textContent = css;
  }
  // Custom CSS (Advanced, every element): "selector" = the element, like
  // silver_custom_css_compile() in inc/helpers/helpers-custom-css.php.
  function customCss(css, selector) {
    css = String(css || '').replace(/</g, '').trim();
    if (!css) return '';
    if (css.indexOf('{') < 0) css = 'selector{' + css + '}';
    return css.replace(/(^|[^\w-])selector(?![\w-])/g, function (all, before) { return before + selector; });
  }
  function applyCustomCss(shortcode) {
    if (!shortcode || !shortcode.$element || !shortcode.options) return;
    var root = shortcode.$element.filter(function () {
      return this.nodeType === 1 && !/^(STYLE|SCRIPT)$/.test(this.tagName);
    }).first();
    if (!root.length) return;
    var key = 'silver-css-' + shortcode.$id;
    var doc = root[0].ownerDocument;
    var style = doc.getElementById(key);
    var css = customCss(shortcode.options.customCss, '[data-silver-css="' + key + '"]');
    if (!css) { if (style) style.parentNode.removeChild(style); return; }
    root.attr('data-silver-css', key);
    if (!style) {
      style = doc.createElement('style');
      style.id = key;
      (doc.head || doc.documentElement).appendChild(style);
    }
    style.textContent = css;
  }
  app.run(['$templateCache', function (cache) {
    cache.put('components/ux-option/types/css-value.html',
      '<ux-option-css-value option="$ctrl.option" model="$ctrl.model"></ux-option-css-value>');
  }]);
  app.component('uxOptionCssValue', {
    bindings: { option: '<', model: '=' },
    controller: function () {
      this.$onChanges = function () { this.draft = this.model; };
      this.$doCheck = function () {
        if (this.previous !== this.model) {
          this.draft = this.model;
          this.previous = this.model;
          this.invalid = false;
        }
      };
      this.change = function () {
        var value = String(this.draft || '').trim();
        // UX Builder passes option keys in camelCase (css_property -> cssProperty).
        var property = this.option.cssProperty || this.option.css_property || 'gap';
        this.invalid = !!value && (property === 'order'
          ? !/^[+-]?\d+$/.test(value)
          : /[;{}<>\\]/.test(value) || !window.CSS.supports(property, length(value)));
        if (!this.invalid) this.model = value;
      };
      // Presets (option "presets": value + label), e.g. the theme gap.
      this.pick = function (value) {
        this.model = String(value);
        this.draft = this.model;
        this.invalid = false;
      };
      this.reset = function () {
        this.model = this.option.default == null ? '' : String(this.option.default);
        this.draft = this.model;
        this.invalid = false;
      };
    },
    template: '<div class="silver-builder-css-value">' +
      '<input type="text" ng-model="$ctrl.draft" ng-change="$ctrl.change()" ng-attr-aria-label="{{$ctrl.option.heading}}" ng-attr-aria-invalid="{{$ctrl.invalid}}" placeholder="{{$ctrl.option.placeholder}}">' +
      '<button type="button" class="silver-builder-reset" ng-click="$ctrl.reset()" title="Reset to default for this screen" ng-attr-aria-label="Reset {{$ctrl.option.heading}} to default for this screen"></button></div>' +
      '<div class="silver-builder-css-presets" ng-if="$ctrl.option.presets.length">' +
      '<button type="button" ng-repeat="preset in $ctrl.option.presets" ng-click="$ctrl.pick(preset.value)" ng-class="{\'is-active\': $ctrl.model === preset.value}" title="{{preset.value}}">{{preset.label || preset.value}}</button></div>' +
      '<small ng-if="$ctrl.invalid" role="alert">Enter a valid CSS value (Order requires an integer).</small>'
  });

  // Options already resolve to the selected preview breakpoint in Builder.
  app.run(['$rootScope', '$injector', function ($rootScope, $injector) {
    if (!window.UxBuilder) return;
    function applyOrder(shortcode) {
      if (!shortcode || !shortcode.$element || !shortcode.options) return;
      var value = shortcode.options.order;
      var elements = shortcode.$element.filter(function () {
        return this.nodeType === 1 && !/^(STYLE|SCRIPT)$/.test(this.tagName);
      });
      elements.css('order', /^[+-]?\d+$/.test(String(value)) ? value : '');
    }
    function applyAll(shortcode) {
      applyOrder(shortcode);
      applyShadow(shortcode);
      applyCustomCss(shortcode);
    }
    function rootNode(shortcode) {
      var nodes = shortcode.$element || [];
      for (var i = 0; i < nodes.length; i++) {
        if (nodes[i].nodeType === 1 && !/^(STYLE|SCRIPT)$/.test(nodes[i].tagName)) return nodes[i];
      }
      return null;
    }
    // Events carry the shortcode ("shortcode-attached") or an object with it
    // ("shortcode-changed": { shortcode, options, oldOptions }).
    function unwrap(event) {
      return event && !event.$element && event.shortcode ? event.shortcode : event;
    }

    // Preview document: every element of the page, also the ones already
    // there when the builder opens ("shortcode-attached" only comes for new
    // elements). Each digest compares the options and the root node of each
    // element with the last ones applied (a re-render makes a new node).
    if (window.frameElement && $injector.has('store')) {
      var store = $injector.get('store');
      var applied = new WeakMap();
      var sync = function (shortcode) {
        if (!shortcode) return;
        if (shortcode.$element && shortcode.options) {
          var o = shortcode.options;
          var sig = [o.order, o.customCss].concat(shadowKeys.map(function (k) { return o[k]; })).join('|');
          var node = rootNode(shortcode);
          var last = applied.get(shortcode);
          if (node && (!last || last.sig !== sig || last.node !== node)) {
            applied.set(shortcode, { sig: sig, node: node });
            applyAll(shortcode);
          }
        }
        var children = shortcode.children || [];
        for (var i = 0; i < children.length; i++) sync(children[i]);
      };
      $rootScope.$watch(function () {
        if (store.postContent) sync(store.postContent);
      });
    }

    window.UxBuilder.on('shortcode-detached', function (event) {
      var shortcode = unwrap(event);
      if (shortcode && shortcode.$element && shortcode.$element[0]) {
        var doc = shortcode.$element[0].ownerDocument;
        ['silver-shadow-', 'silver-css-'].forEach(function (prefix) {
          var style = doc.getElementById(prefix + shortcode.$id);
          if (style) style.parentNode.removeChild(style);
        });
      }
    });
    ['shortcode-attached', 'shortcode-changed', 'shortcode-recompiled'].forEach(function (name) {
      window.UxBuilder.on(name, function (event) { applyAll(unwrap(event)); });
    });
  }]);
})(window.angular, window);
