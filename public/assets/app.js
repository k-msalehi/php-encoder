(function () {
  'use strict';

  // Confirm destructive forms before submitting.
  document.addEventListener('submit', function (event) {
    var form = event.target && event.target.closest ? event.target.closest('form[data-confirm]') : null;
    if (form && !window.confirm(form.getAttribute('data-confirm') || 'Are you sure?')) {
      event.preventDefault();
    }
  });

  // Copy buttons: <button data-copy="value">.
  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(text);
    }
    return new Promise(function (resolve, reject) {
      var area = document.createElement('textarea');
      area.value = text;
      area.setAttribute('readonly', '');
      area.className = 'sr-only';
      document.body.appendChild(area);
      area.select();
      try {
        document.execCommand('copy') ? resolve() : reject(new Error('copy failed'));
      } catch (err) {
        reject(err);
      }
      document.body.removeChild(area);
    });
  }

  document.addEventListener('click', function (event) {
    var btn = event.target && event.target.closest ? event.target.closest('[data-copy]') : null;
    if (!btn) {
      return;
    }
    var value = btn.getAttribute('data-copy') || '';
    var label = btn.querySelector('span');
    var original = label ? label.textContent : '';
    copyText(value).then(function () {
      if (label) {
        label.textContent = 'Copied';
        window.setTimeout(function () { label.textContent = original; }, 1600);
      }
    }).catch(function () {
      if (label) {
        label.textContent = 'Press Ctrl+C';
        window.setTimeout(function () { label.textContent = original; }, 2000);
      }
    });
  });

  // File tree: folder checkboxes toggle their subtree; folder state follows its files.
  var treeRoot = document.getElementById('file-tree');
  if (treeRoot) {
    var dirBox = function (li) {
      var row = li.firstElementChild;
      return row ? row.querySelector('.tree-dir') : null;
    };
    var refreshDir = function (li) {
      var cb = dirBox(li);
      if (!cb) {
        return;
      }
      var files = li.querySelectorAll('.tree-file');
      var total = files.length;
      var checked = 0;
      for (var i = 0; i < total; i++) {
        if (files[i].checked) {
          checked++;
        }
      }
      cb.checked = total > 0 && checked === total;
      cb.indeterminate = checked > 0 && checked < total;
    };
    var refreshAncestors = function (el) {
      var li = el.closest('li.tree-dir-item');
      while (li) {
        refreshDir(li);
        var parentLi = li.parentElement ? li.parentElement.closest('li.tree-dir-item') : null;
        li = parentLi;
      }
    };

    treeRoot.querySelectorAll('.tree-file').forEach(function (cb) {
      cb.addEventListener('change', function () { refreshAncestors(cb); });
    });
    treeRoot.querySelectorAll('.tree-dir').forEach(function (cb) {
      cb.addEventListener('change', function () {
        var li = cb.closest('li.tree-dir-item');
        if (!li) {
          return;
        }
        li.querySelectorAll('.tree-file, .tree-dir').forEach(function (child) {
          child.checked = cb.checked;
          child.indeterminate = false;
        });
        refreshDir(li);
        refreshAncestors(li);
      });
    });

    document.querySelectorAll('[data-tree]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var mode = btn.getAttribute('data-tree');
        treeRoot.querySelectorAll('.tree-file').forEach(function (cb) {
          if (mode === 'all') {
            cb.checked = true;
          } else if (mode === 'none') {
            cb.checked = false;
          } else {
            cb.checked = cb.getAttribute('data-php') === '1';
          }
        });
        var dirs = treeRoot.querySelectorAll('li.tree-dir-item');
        for (var i = dirs.length - 1; i >= 0; i--) {
          refreshDir(dirs[i]);
        }
      });
    });
  }

  // Changing the project updates the default license URL / product name if they were not customised.
  var projectSelect = document.getElementById('project_id');
  if (projectSelect && projectSelect.hasAttribute('data-project-defaults')) {
    var defaults = {};
    try {
      defaults = JSON.parse(projectSelect.getAttribute('data-project-defaults') || '{}');
    } catch (err) {
      defaults = {};
    }
    var urlInput = document.getElementById('license_url');
    var productInput = document.getElementById('product');
    var previous = projectSelect.value;
    var initial = defaults[previous] || { url: '', product: '' };
    projectSelect.dataset.prevUrl = initial.url || '';
    projectSelect.dataset.prevProduct = initial.product || '';
    projectSelect.addEventListener('change', function () {
      var next = defaults[projectSelect.value] || { url: '', product: '' };
      if (urlInput && (urlInput.value === '' || urlInput.value === projectSelect.dataset.prevUrl)) {
        urlInput.value = next.url || '';
      }
      if (productInput && (productInput.value === '' || productInput.value === projectSelect.dataset.prevProduct)) {
        productInput.value = next.product || '';
      }
      projectSelect.dataset.prevUrl = next.url || '';
      projectSelect.dataset.prevProduct = next.product || '';
    });
  }

  // Auto-submit filter selects.
  document.querySelectorAll('select[data-autosubmit]').forEach(function (select) {
    select.addEventListener('change', function () {
      if (select.form) {
        select.form.submit();
      }
    });
  });
})();
