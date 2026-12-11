(function (angular, window) {
  'use strict';
  if (!angular) return;
  var app = angular.module('uxBuilder');
  // A number alone gets the unit of the option (rem by default; px, deg or
  // none for the Vị trí & Biến đổi options).
  function length(value, unit) {
    value = value == null ? '' : String(value).trim();
    return /^-?(?:\d+(?:\.\d*)?|\.\d+)$/.test(value) ? value + (unit == null ? 'rem' : unit) : value;
  }
  app.filter('silverCssValue', function () { return length; });

  // Shape divider fill holding a CSS gradient (silver_css_gradient_to_svg()):
  // an SVG gradient in the preview document, the fill points at it.
  function svgGradient(value, id) {
    var found = /^(?:repeating-)?(linear|radial)-gradient\((.*)\)$/i.exec(String(value || '').trim());
    if (!found) return '';
    var parts = [], depth = 0, part = '';
    found[2].split('').forEach(function (c) {
      if (c === '(') depth++;
      if (c === ')') depth--;
      if (c === ',' && !depth) { parts.push(part.trim()); part = ''; return; }
      part += c;
    });
    if (part.trim()) parts.push(part.trim());
    var angle = 180;
    var sides = { 'to top': 0, 'to top right': 45, 'to right top': 45, 'to right': 90, 'to bottom right': 135, 'to right bottom': 135, 'to bottom': 180, 'to bottom left': 225, 'to left bottom': 225, 'to left': 270, 'to top left': 315, 'to left top': 315 };
    if (found[1].toLowerCase() === 'linear' && parts.length) {
      var first = parts[0].toLowerCase().replace(/\s+/g, ' ');
      var unit = /^(-?[\d.]+)(deg|turn|rad|grad)$/.exec(first);
      if (unit) { angle = parseFloat(unit[1]) * { deg: 1, turn: 360, rad: 180 / Math.PI, grad: 0.9 }[unit[2]]; parts.shift(); }
      else if (sides.hasOwnProperty(first)) { angle = sides[first]; parts.shift(); }
    } else if (parts.length && /^(circle|ellipse|closest|farthest|at\s)/i.test(parts[0])) {
      parts.shift();
    }
    var stops = parts.map(function (p) {
      var m = /^(.+?)(?:\s+(-?[\d.]+)%)?(?:\s+-?[\d.]+%)?$/.exec(p);
      return m ? { color: m[1].trim(), offset: m[2] != null ? Math.max(0, Math.min(100, parseFloat(m[2]))) : null } : null;
    }).filter(Boolean);
    var n = stops.length;
    if (n < 2) return '';
    if (stops[0].offset == null) stops[0].offset = 0;
    if (stops[n - 1].offset == null) stops[n - 1].offset = 100;
    for (var i = 1; i < n - 1; i++) {
      if (stops[i].offset != null) continue;
      var next = i + 1;
      while (stops[next].offset == null) next++;
      stops[i].offset = stops[i - 1].offset + (stops[next].offset - stops[i - 1].offset) / (next - i + 1);
    }
    var esc = function (s) { return String(s).replace(/[&"<>]/g, ''); };
    var markup = stops.map(function (s) { return '<stop offset="' + s.offset + '%" stop-color="' + esc(s.color) + '"/>'; }).join('');
    if (found[1].toLowerCase() === 'radial') return '<radialGradient id="' + id + '" cx="50%" cy="50%" r="50%">' + markup + '</radialGradient>';
    var rad = angle * Math.PI / 180, dx = Math.sin(rad) * 50, dy = -Math.cos(rad) * 50;
    return '<linearGradient id="' + id + '" x1="' + (50 - dx) + '%" y1="' + (50 - dy) + '%" x2="' + (50 + dx) + '%" y2="' + (50 + dy) + '%">' + markup + '</linearGradient>';
  }
  app.filter('silverSvgFill', function () {
    return function (value, key) {
      if (!/gradient\(/i.test(String(value || ''))) return value;
      var id = 'sv-grad-' + String(key).replace(/[^\w-]/g, '');
      var markup = svgGradient(value, id);
      if (!markup) return '';
      var doc = window.document;
      var holder = doc.getElementById('sv-grad-holder-' + id);
      if (!holder) {
        holder = doc.createElement('div');
        holder.id = 'sv-grad-holder-' + id;
        holder.setAttribute('aria-hidden', 'true');
        holder.style.cssText = 'position:absolute;width:0;height:0;overflow:hidden';
        (doc.body || doc.documentElement).appendChild(holder);
      }
      var svg = '<svg width="0" height="0"><defs>' + markup + '</defs></svg>';
      if (holder.innerHTML !== svg) holder.innerHTML = svg;
      return 'url(#' + id + ')';
    };
  });

  // Box Shadow group (commons/box-shadow.php) in the preview templates, as
  // silver_builder_box_shadow_style() prints it:
  // {{ shortcode.options | silverBoxShadow : shortcode.$id : '> .col-inner' }}
  var shadowLevels = {
    '1': '0 1px 3px -2px rgba(0,0,0,.12), 0 1px 2px rgba(0,0,0,.24)',
    '2': '0 3px 6px -4px rgba(0,0,0,.16), 0 3px 6px rgba(0,0,0,.23)',
    '3': '0 10px 20px rgba(0,0,0,.19), 0 6px 6px rgba(0,0,0,.22)',
    '4': '0 14px 28px rgba(0,0,0,.25), 0 10px 10px rgba(0,0,0,.1)',
    '5': '0 30px 40px 0 rgba(0,0,0,.2)',
    'none': 'none',
    'sm': 'var(--sv-shadow-sm, 0 1px 2px rgba(15, 23, 42, 0.05))',
    'md': 'var(--sv-shadow, 0 4px 12px -2px rgba(15, 23, 42, 0.08), 0 2px 4px -2px rgba(15, 23, 42, 0.04))',
    'lg': 'var(--sv-shadow-lg, 0 12px 32px -8px rgba(15, 23, 42, 0.16), 0 0 0 1px rgba(15, 23, 42, 0.04))',
    'glow': 'var(--sv-shadow, 0 4px 12px -2px rgba(15, 23, 42, 0.08), 0 2px 4px -2px rgba(15, 23, 42, 0.04)), var(--sv-glow, 0 0 #0000)'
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
    message_box: '', tabgroup: '> .tab-panels', ux_menu: '', ux_hotspot: 'a', accordion: '',
    text: '', ux_banner_grid: '.col > .col-inner', ux_slider: ''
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
  // Vị trí & Biến đổi (inc/helpers/helpers-position.php), for the preview
  // breakpoint: the options already hold its values.
  function positionCss(o, selector) {
    var declarations = [];
    function add(property, value, unit) {
      value = value == null ? '' : String(value).trim();
      if (!value || /[;{}<>"'\\]/.test(value)) return;
      value = length(value, unit);
      if (window.CSS && window.CSS.supports(property, value)) declarations.push(property + ':' + value + ' !important');
    }
    if (/^(static|relative|absolute|fixed|sticky)$/.test(o.posType || '')) declarations.push('position:' + o.posType + ' !important');
    add('top', o.posTop, 'px');
    add('right', o.posRight, 'px');
    add('bottom', o.posBottom, 'px');
    add('left', o.posLeft, 'px');
    add('z-index', o.posZ, '');
    if (/^(center|top|bottom|left|right|top left|top right|bottom left|bottom right)$/.test(o.tfOrigin || '')) declarations.push('transform-origin:' + o.tfOrigin + ' !important');
    // Translate / rotate / scale / flip as variables, the hover effect on top
    // (silver_position_transform_vars() / silver_position_hover_effects()).
    function valid(property, value, unit) {
      value = value == null ? '' : String(value).trim();
      if (!value || /[;{}<>"'\\]/.test(value)) return '';
      value = length(value, unit);
      return window.CSS && window.CSS.supports(property, value) ? value : '';
    }
    var hovers = {
      'zoom-in': 'scale:calc(var(--sv-sx) * 1.05) calc(var(--sv-sy) * 1.05)',
      'zoom': 'scale:calc(var(--sv-sx) * 1.1) calc(var(--sv-sy) * 1.1)',
      'zoom-out': 'scale:calc(var(--sv-sx) * 0.95) calc(var(--sv-sy) * 0.95)',
      'lift': 'translate:var(--sv-tx) calc(var(--sv-ty) - 6px)',
      'rotate': 'rotate:calc(var(--sv-r) + 3deg)'
    };
    var hover = hovers[o.tfHover] || '';
    var css = '';
    if (o.tfX || o.tfY || o.tfRotate || o.tfScale || o.tfFlip || hover) {
      var tx = valid('translate', o.tfX, 'px'), ty = valid('translate', o.tfY, 'px');
      var r = valid('rotate', o.tfRotate, 'deg');
      var scale = valid('scale', o.tfScale, '');
      var sx = 1, sy = 1;
      if (scale && scale !== 'none' && !/^(inherit|initial|unset|revert)$/.test(scale)) {
        var parts = scale.split(/\s+/).map(function (part) {
          return /%$/.test(part) ? parseFloat(part) / 100 : parseFloat(part);
        });
        sx = parts[0];
        sy = parts.length > 1 ? parts[1] : parts[0];
      }
      var flip = String(o.tfFlip || '');
      if (flip === 'x' || flip === 'xy') sx = -sx;
      if (flip === 'y' || flip === 'xy') sy = -sy;
      declarations.push('--sv-tx:' + (tx && tx !== 'none' ? tx : '0px'), '--sv-ty:' + (ty && ty !== 'none' ? ty : '0px'),
        '--sv-r:' + (r && r !== 'none' ? r : '0deg'), '--sv-sx:' + sx, '--sv-sy:' + sy,
        'translate:var(--sv-tx) var(--sv-ty) !important', 'rotate:var(--sv-r) !important', 'scale:var(--sv-sx) var(--sv-sy) !important');
      if (hover) {
        declarations.push('transition:translate .3s, rotate .3s, scale .3s, box-shadow .3s, color .3s, background-color .3s, border-color .3s, opacity .3s');
        css = selector + ':hover{' + hover + ' !important}';
      }
    }
    return declarations.length ? selector + '{' + declarations.join(';') + '}' + css : '';
  }
  var positionKeys = ['posType', 'posTop', 'posRight', 'posBottom', 'posLeft', 'posZ', 'tfX', 'tfY', 'tfRotate', 'tfScale', 'tfFlip', 'tfHover', 'tfOrigin'];
  function applyPosition(shortcode) {
    if (!shortcode || !shortcode.$element || !shortcode.options) return;
    var root = shortcode.$element.filter(function () {
      return this.nodeType === 1 && !/^(STYLE|SCRIPT)$/.test(this.tagName);
    }).first();
    if (!root.length) return;
    var key = 'silver-pos-' + shortcode.$id;
    var doc = root[0].ownerDocument;
    var style = doc.getElementById(key);
    var css = positionCss(shortcode.options, '[data-silver-pos="' + key + '"]');
    if (!css) { if (style) style.parentNode.removeChild(style); return; }
    root.attr('data-silver-pos', key);
    if (!style) {
      style = doc.createElement('style');
      style.id = key;
      (doc.head || doc.documentElement).appendChild(style);
    }
    style.textContent = css;
  }
  // Khoảng cách (inc/helpers/helpers-spacing.php): window.silverSpacingMap
  // (silver_spacing_map()), "-" = empty side, one value of an old field = its sides.
  function spacingLength(value) {
    value = value == null ? '' : String(value).trim();
    if (!value || value === '-') return '';
    if (/^-?(?:\d+(?:\.\d*)?|\.\d+)$/.test(value)) return (parseFloat(value) === 0 ? '0' : value) + 'px';
    if (/^-?(?:\d+(?:\.\d*)?|\.\d+)(?:px|em|rem|%|vh|vw|vmin|vmax|svh|dvh|ch|ex)$/i.test(value) || /^auto$/i.test(value) || /^var\(--[\w-]+\)$/.test(value)) return value;
    return '';
  }
  function spacingCss(shortcode, selector) {
    var map = window.silverSpacingMap;
    var o = shortcode.options;
    var base = String(shortcode.tag || (shortcode.data && shortcode.data.tag) || '').replace(/_inner(?:_\d+)?$/, '');
    if (!map || !map.tags || map.tags.indexOf(base) < 0) return '';
    var exclude = (map.exclude && map.exclude[base]) || [];
    var css = '';
    ['margin', 'padding'].forEach(function (key) {
      if (exclude.indexOf(key) >= 0) return;
      var value = o[key] == null ? '' : String(o[key]).trim();
      if (!value) return;
      var tokens = value.split(/\s+/);
      if (tokens.length > 4) return;
      var legacy = map.legacy && map.legacy[base] && map.legacy[base][key];
      var sides = {};
      if (tokens.length === 1 && legacy && legacy.length) {
        legacy.forEach(function (side) { sides[side] = tokens[0]; });
      } else {
        var t = tokens.length === 1 ? [tokens[0], tokens[0], tokens[0], tokens[0]]
          : tokens.length === 2 ? [tokens[0], tokens[1], tokens[0], tokens[1]]
          : tokens.length === 3 ? [tokens[0], tokens[1], tokens[2], tokens[1]] : tokens;
        sides = { top: t[0], right: t[1], bottom: t[2], left: t[3] };
      }
      var declarations = [];
      ['top', 'right', 'bottom', 'left'].forEach(function (side) {
        var length = spacingLength(sides[side]);
        if (length) declarations.push(key + '-' + side + ':' + length + ' !important');
      });
      var target = map.targets && map.targets[base] && map.targets[base][key];
      if (declarations.length) css += (target ? selector + ' ' + target : selector) + '{' + declarations.join(';') + '}';
    });
    return css;
  }
  // Khung (inc/helpers/helpers-frame.php): window.silverFrameMap
  // (silver_frame_map()); the preview has the values of its screen, so an
  // empty border side is 0 there.
  function frameCss(shortcode, selector) {
    var map = window.silverFrameMap, space = window.silverSpacingMap;
    var o = shortcode.options;
    var base = String(shortcode.tag || (shortcode.data && shortcode.data.tag) || '').replace(/_inner(?:_\d+)?$/, '');
    if (!map || !space || !space.tags || space.tags.indexOf(base) < 0) return '';
    var exclude = (map.exclude && map.exclude[base]) || [];
    var keys = ['border', 'borderStyle', 'borderColor', 'radius'];
    var names = { border: 'border', borderStyle: 'border_style', borderColor: 'border_color', radius: 'radius' };
    keys = keys.filter(function (k) { return exclude.indexOf(names[k]) < 0; });
    function sides(value) {
      value = value == null ? '' : String(value).trim();
      if (!value) return null;
      var t = value.split(/\s+/);
      if (t.length > 4) return null;
      t = t.length === 1 ? [t[0], t[0], t[0], t[0]] : t.length === 2 ? [t[0], t[1], t[0], t[1]] : t.length === 3 ? [t[0], t[1], t[2], t[1]] : t;
      return t.map(spacingLength);
    }
    var groups = {};
    function add(key, declaration) {
      var target = map.targets && map.targets[base] && map.targets[base][names[key]];
      var sel = target ? target.split(',').map(function (part) {
        part = part.trim();
        return part.charAt(0) === '&' ? selector + part.slice(1) : selector + ' ' + part;
      }).join(',') : selector;
      (groups[sel] = groups[sel] || []).push(declaration + ' !important');
    }
    var unsetZero = (map.unset_zero && map.unset_zero[base]) || [];
    var hasBorder = keys.indexOf('border') >= 0 && sides(o.border);
    if (hasBorder) {
      var w = sides(o.border);
      ['top', 'right', 'bottom', 'left'].forEach(function (side, i) { add('border', 'border-' + side + '-width:' + (w[i] || '0')); });
    }
    if (keys.indexOf('borderStyle') >= 0) {
      var style = String(o.borderStyle || '');
      if (/^(solid|dashed|dotted|double|none)$/.test(style)) add('borderStyle', 'border-style:' + style);
      else if (hasBorder) add('borderStyle', 'border-style:solid');
    }
    if (keys.indexOf('borderColor') >= 0) {
      var color = String(o.borderColor || '').trim();
      var fallback = map.color && map.color[base];
      if (color && !/[;{}<>"'\\]/.test(color)) add('borderColor', 'border-color:' + color);
      else if (hasBorder && fallback) add('borderColor', 'border-color:' + fallback);
    }
    if (keys.indexOf('radius') >= 0 && !(String(o.radius).trim() === '0' && unsetZero.indexOf('radius') >= 0)) {
      var r = sides(o.radius);
      if (r) ['top-left', 'top-right', 'bottom-right', 'bottom-left'].forEach(function (corner, i) { if (r[i]) add('radius', 'border-' + corner + '-radius:' + r[i]); });
      if (r && map.clip && map.clip.indexOf(base) >= 0) (groups[selector] = groups[selector] || []).push('overflow:hidden !important');
    }
    return Object.keys(groups).map(function (sel) { return sel + '{' + groups[sel].join(';') + '}'; }).join('');
  }
  // Màu nền (inc/helpers/helpers-background.php): window.silverBackgroundMap.
  function backgroundCss(shortcode, selector) {
    var map = window.silverBackgroundMap;
    var base = String(shortcode.tag || (shortcode.data && shortcode.data.tag) || '').replace(/_inner(?:_\d+)?$/, '');
    var value = String(shortcode.options.bgColor || '').trim();
    if (!map || !map.tags || map.tags.indexOf(base) < 0 || !value || /[;{}<>"'\\]/.test(value)) return '';
    var target = map.targets && map.targets[base];
    var sel = target ? selector + ' ' + target : selector;
    return sel + '{' + (/gradient\(/i.test(value) ? 'background-image:' + value : 'background-color:' + value) + ' !important}';
  }
  // Màu chữ / Căn chữ (inc/helpers/helpers-text.php): window.silverTextMap.
  function textCss(shortcode, selector) {
    var map = window.silverTextMap;
    if (!map) return '';
    var base = String(shortcode.tag || (shortcode.data && shortcode.data.tag) || '').replace(/_inner(?:_\d+)?$/, '');
    var target = map.targets && map.targets[base];
    var sel = target ? selector + ', ' + selector + ' ' + target : selector;
    var out = [];
    var color = String(shortcode.options.fontColor || '').trim();
    if (map.color && map.color.indexOf(base) >= 0 && color && !/[;{}<>"'\\]/.test(color)) out.push('color:' + color + ' !important');
    var align = String(shortcode.options.textAlign || '').trim();
    if (map.align && map.align.indexOf(base) >= 0 && (map.own_align || []).indexOf(base) < 0 && /^(left|center|right|justify)$/.test(align)) out.push('text-align:' + align + ' !important');
    return out.length ? sel + '{' + out.join(';') + '}' : '';
  }
  function applySpacing(shortcode) {
    if (!shortcode || !shortcode.$element || !shortcode.options) return;
    var root = shortcode.$element.filter(function () {
      return this.nodeType === 1 && !/^(STYLE|SCRIPT)$/.test(this.tagName);
    }).first();
    if (!root.length) return;
    var key = 'silver-space-' + shortcode.$id;
    var doc = root[0].ownerDocument;
    var style = doc.getElementById(key);
    var css = spacingCss(shortcode, '[data-silver-space="' + key + '"]') + frameCss(shortcode, '[data-silver-space="' + key + '"]') + backgroundCss(shortcode, '[data-silver-space="' + key + '"]') + textCss(shortcode, '[data-silver-space="' + key + '"]');
    if (!css) { if (style) style.parentNode.removeChild(style); return; }
    root.attr('data-silver-space', key);
    if (!style) {
      style = doc.createElement('style');
      style.id = key;
      (doc.head || doc.documentElement).appendChild(style);
    }
    style.textContent = css;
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
        var unit = this.option.numberUnit != null ? this.option.numberUnit : this.option.number_unit;
        this.invalid = !!value && (property === 'order'
          ? !/^[+-]?\d+$/.test(value)
          : /[;{}<>\\]/.test(value) || !window.CSS.supports(property, length(value, unit)));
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
      // Lists: "order" is the query order, the flex one is "flexOrder".
      var value = shortcode.options.flexOrder != null ? shortcode.options.flexOrder : shortcode.options.order;
      var elements = shortcode.$element.filter(function () {
        return this.nodeType === 1 && !/^(STYLE|SCRIPT)$/.test(this.tagName);
      });
      elements.css('order', /^[+-]?\d+$/.test(String(value)) ? value : '');
    }
    function applyAll(shortcode) {
      applyOrder(shortcode);
      applyShadow(shortcode);
      applyCustomCss(shortcode);
      applyPosition(shortcode);
      applySpacing(shortcode);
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
          var sig = [o.order, o.flexOrder, o.customCss, o.margin, o.padding, o.border, o.borderStyle, o.borderColor, o.radius, o.bgColor, o.fontColor, o.textAlign].concat(shadowKeys.concat(positionKeys).map(function (k) { return o[k]; })).join('|');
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
        ['silver-shadow-', 'silver-css-', 'silver-pos-', 'silver-space-'].forEach(function (prefix) {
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
