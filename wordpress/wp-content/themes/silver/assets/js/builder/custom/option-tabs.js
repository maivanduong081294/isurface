/**
 * Tabs of the element panel: Nội dung / Kiểu / Nâng cao.
 *
 * The top-level groups carry their tab ("silverTab", set by
 * silver_builder_option_tabs() in inc/builder/option-layout.php). The
 * template of the uxOptions component gets a tab bar and shows the groups of
 * the active tab only. Options without a tab (nested groups, post settings,
 * small elements) always show. The active tab stays when another element is
 * opened.
 */
(function (angular, window) {
  'use strict';
  if (!angular) return;
  var app = angular.module('uxBuilder');
  var TABS = [
    { id: 'content', label: 'Nội dung' },
    { id: 'style', label: 'Kiểu' },
    { id: 'advanced', label: 'Nâng cao' }
  ];
  var KEY = 'silverOptionTab';
  var cache = typeof WeakMap === 'function' ? new WeakMap() : null;

  // Tabs that have groups in these options (same array for the same options,
  // so the digest stays stable).
  function tabsOf(options) {
    if (!options || !options.length) return [];
    if (cache && cache.has(options)) return cache.get(options);
    var used = {};
    options.forEach(function (option) {
      if (option && option.silverTab) used[option.silverTab] = true;
    });
    var tabs = TABS.filter(function (tab) { return used[tab.id]; });
    if (tabs.length < 2) tabs = [];
    if (cache) cache.set(options, tabs);
    return tabs;
  }

  app.config(['$provide', function ($provide) {
    $provide.decorator('uxOptionsDirective', ['$delegate', function ($delegate) {
      var directive = $delegate[0];
      if (!directive || typeof directive.template !== 'string' || directive.template.indexOf('<ux-option class="option"') < 0) {
        return $delegate; // Another builder version: the panel stays as it is.
      }
      directive.template = directive.template.replace('<ux-option class="option"',
        '<div class="silver-option-tabs" role="tablist" ng-if="$root.silverOptionTabs($ctrl.options).length">' +
          '<button type="button" role="tab" ng-repeat="tab in $root.silverOptionTabs($ctrl.options) track by tab.id"' +
          ' ng-class="{\'is-active\': $root.silverOptionTab($ctrl.options) === tab.id}"' +
          ' aria-selected="{{ $root.silverOptionTab($ctrl.options) === tab.id }}"' +
          ' ng-click="$root.silverSetOptionTab(tab.id)">{{:: tab.label }}</button>' +
        '</div>' +
        '<ux-option class="option" ng-show="!option.silverTab || option.silverTab === $root.silverOptionTab($ctrl.options)"');
      // A group whose options are all hidden by their conditions (Stack:
      // Nội dung holds Slider Style only, shown for the Slider layout) is
      // hidden too, not left as an empty heading.
      var cond = 'ng-if="$ctrl.validOptionConditions(option)"';
      var Controller = directive.controller;
      if (directive.template.indexOf(cond) >= 0 && Controller && Controller.prototype && Controller.prototype.validOptionConditions) {
        Controller.prototype.silverHasOptions = function (option, depth) {
          if (!option || option.type !== 'group') return true;
          if ((depth || 0) > 5) return true;
          var children = option.options;
          if (!children) return true;
          var list = Array.isArray(children) ? children : Object.keys(children).map(function (key) { return children[key]; });
          if (!list.length) return false;
          for (var i = 0; i < list.length; i++) {
            var child = list[i];
            if (!child || child.type === 'hidden' || child.hidden) continue;
            var valid;
            try { valid = this.validOptionConditions(child); } catch (e) { valid = true; }
            if (valid && this.silverHasOptions(child, (depth || 0) + 1)) return true;
          }
          return false;
        };
        directive.template = directive.template.replace(cond,
          'ng-if="$ctrl.validOptionConditions(option) && $ctrl.silverHasOptions(option)"');
      }
      return $delegate;
    }]);
  }]);

  // Styles of the tab bar (here: no stylesheet version to bump).
  function addStyle() {
    if (document.getElementById('silver-option-tabs-style')) return;
    var style = document.createElement('style');
    style.id = 'silver-option-tabs-style';
    style.textContent =
      '.silver-option-tabs{position:sticky;top:0;z-index:100;display:flex;gap:2px;margin:0 -20px 12px;padding:8px 20px;background:#1c2024;border-bottom:1px solid rgba(255,255,255,.12);box-shadow:0 6px 8px -6px rgba(0,0,0,.6);transform:translateZ(0)}' +
      '.app-stack .wrapper-inner .silver-option-tabs,app-stack .wrapper-inner .silver-option-tabs{top:-30px}' +
      'app-sidebar-view .view-body .silver-option-tabs{top:-20px}' +
      '.silver-option-tabs button{flex:1;padding:8px 4px;border:0;border-radius:3px;background:transparent;color:rgba(255,255,255,.65);font-size:13px;font-weight:600;cursor:pointer}' +
      '.silver-option-tabs button:hover{color:#fff;background:rgba(255,255,255,.06)}' +
      '.silver-option-tabs button.is-active{color:#fff;background:rgba(255,255,255,.12);box-shadow:inset 0 -2px 0 #00a0d2}' +
      '.silver-option-tabs button:focus-visible{outline:2px solid #00a0d2;outline-offset:1px}';
    (document.head || document.documentElement).appendChild(style);
  }

  app.run(['$rootScope', function ($rootScope) {
    addStyle();
    var current = 'content';
    try { current = window.localStorage.getItem(KEY) || 'content'; } catch (e) {}
    $rootScope.silverOptionTabs = tabsOf;
    // The chosen tab, else the first tab of the element.
    $rootScope.silverOptionTab = function (options) {
      var tabs = tabsOf(options);
      if (!tabs.length) return '';
      for (var i = 0; i < tabs.length; i++) {
        if (tabs[i].id === current) return current;
      }
      return tabs[0].id;
    };
    $rootScope.silverSetOptionTab = function (id) {
      current = id;
      try { window.localStorage.setItem(KEY, id); } catch (e) {}
    };
  }]);
})(window.angular, window);
