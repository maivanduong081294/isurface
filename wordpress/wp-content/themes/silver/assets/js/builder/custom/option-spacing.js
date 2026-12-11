/**
 * Khoảng cách fields (margins with allow_empty, inc/builder/option-normalize.php):
 * a side left empty is saved as "-" ("10px - 20px -") and keeps the theme
 * value; the core field fills empty sides with 0px.
 */
(function (angular) {
  'use strict';
  if (!angular) return;
  var app = angular.module('uxBuilder');

  app.config(['$provide', function ($provide) {
    if (!$provide.decorator) return;
    try {
      $provide.decorator('uxOptionMarginsDirective', ['$delegate', function ($delegate) {
        var directive = $delegate[0];
        var Controller = directive && directive.controller;
        if (!Controller || !Controller.prototype || Controller.prototype.silverEmptySides) return $delegate;
        var proto = Controller.prototype;
        var normalizeValue = proto.normalizeValue;
        var normalizeValues = proto.normalizeValues;
        var onChange = proto.onChange;
        var clear = proto.clear;
        function empty(value) {
          return value == null || String(value).trim() === '' || String(value).trim() === '-';
        }
        proto.silverEmptySides = true;
        proto.normalizeValue = function (value) {
          if (this.option && this.option.allowEmpty && empty(value)) return '';
          return normalizeValue.call(this, value);
        };
        proto.normalizeValues = function () {
          if (!(this.option && this.option.allowEmpty)) return normalizeValues.call(this);
          for (var key in this.values) {
            this.values[key] = empty(this.values[key]) ? '' : this.normalizeValue(this.values[key]);
          }
        };
        proto.onChange = function (name, value) {
          if (!(this.option && this.option.allowEmpty)) return onChange.call(this, name, value);
          var self = this;
          this.values[name] = value;
          var parts = this.keys.map(function (key) {
            return empty(self.values[key]) ? '-' : self.normalizeValue(self.values[key]);
          });
          this.model = parts.every(function (part) { return part === '-'; }) ? '' : parts.join(' ');
        };
        proto.clear = function () {
          clear.call(this);
          if (this.option && this.option.allowEmpty) this.model = '';
        };
        return $delegate;
      }]);
    } catch (e) {
      // Field not found: the core behaviour stays.
    }
  }]);
})(window.angular);
