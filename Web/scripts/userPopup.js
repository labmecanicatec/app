/*
 * Shows a user's contact details in a Bootstrap popover when a user name is
 * clicked or activated with Enter or Space.
 *
 * Binds `#userName` and `.bindableUser` elements that carry a `data-userid`
 * attribute. The translated loading and error messages come from the data
 * attributes of `#popoverEditMessages` in globalfooter.tpl, with English
 * fallbacks.
 */
var userDetailsCache = new Map();
var activeUserDetailsPopover = null;

var USER_DETAILS_FOCUSABLE = 'a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])';

function getUserDetailsMessages() {
  var source = document.getElementById('popoverEditMessages');
  var data = source ? source.dataset : {};
  return {
    loading: data.working || 'Working...',
    error: data.connectionError || 'Connection error',
  };
}

function escapeUserDetailsText(text) {
  return String(text)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function getUserDetailsLoadingHtml() {
  return (
    '<div class="d-flex align-items-center gap-2" role="status">' +
    '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span>' +
    '<span>' +
    escapeUserDetailsText(getUserDetailsMessages().loading) +
    '</span></div>'
  );
}

function getUserDetailsErrorHtml() {
  return '<div class="text-danger" role="alert">' + escapeUserDetailsText(getUserDetailsMessages().error) + '</div>';
}

document.addEventListener('click', function (event) {
  if (activeUserDetailsPopover && !activeUserDetailsPopover.contains(event.target)) {
    activeUserDetailsPopover.close(false);
  }
});

// Keyboard users who tab away from the name and its popover close it
document.addEventListener('focusin', function (event) {
  if (activeUserDetailsPopover && !activeUserDetailsPopover.contains(event.target)) {
    activeUserDetailsPopover.close(false);
  }
});

document.addEventListener('keydown', function (event) {
  if (!activeUserDetailsPopover) {
    return;
  }

  if (event.key === 'Escape') {
    var focusWasInside = activeUserDetailsPopover.contains(document.activeElement);
    activeUserDetailsPopover.close(focusWasInside);
  } else if (event.key === 'Tab') {
    activeUserDetailsPopover.handleTab(event);
  }
});

window.bindUserDetails = function (elements, options) {
  var targets;
  if (typeof elements === 'string') {
    targets = document.querySelectorAll(elements);
  } else if (elements instanceof Element) {
    targets = [elements];
  } else {
    targets = Array.from(elements || []);
  }

  var settings = Object.assign({ preventClick: true }, options || {});
  targets.forEach(function (element) {
    if (!element || element.dataset.userDetailsBound === '1') {
      return;
    }

    var requestController = null;
    var isOpen = false;
    // Appended to the body: the scrolling participant lists would clip it
    var popover = new bootstrap.Popover(element, {
      trigger: 'manual',
      placement: 'auto',
      container: 'body',
      html: true,
      customClass: 'user-details-popover',
      content: ' ',
    });

    function getPopoverElement() {
      var popoverId = element.getAttribute('aria-describedby');
      return popoverId ? document.getElementById(popoverId) : null;
    }

    function getFocusableInPopover() {
      var popoverElement = getPopoverElement();
      return popoverElement ? Array.from(popoverElement.querySelectorAll(USER_DETAILS_FOCUSABLE)) : [];
    }

    // Calls show() once per opening. Bootstrap 5.3 hides a manual popover
    // when show() runs again while it is open, so content that arrives later
    // replaces the body of the open popover instead.
    function showContent(content) {
      popover.setContent({ '.popover-body': content });
      popover.show();
    }

    function replaceOpenContent(content) {
      var popoverElement = getPopoverElement();
      var body = popoverElement && popoverElement.querySelector('.popover-body');
      if (!body) {
        showContent(content);
        return;
      }

      // The response is rendered by tpl/Ajax/user_popup.tpl, which escapes
      // every user value
      body.innerHTML = content;
      popover.update();
    }

    function closePopover(restoreFocus) {
      if (!isOpen) {
        return;
      }

      isOpen = false;
      element.setAttribute('aria-expanded', 'false');
      if (activeUserDetailsPopover === popoverState) {
        activeUserDetailsPopover = null;
      }
      if (requestController) {
        requestController.abort();
        requestController = null;
      }
      popover.hide();
      if (restoreFocus) {
        element.focus();
      }
    }

    // The popover sits at the end of the body, out of the tab order of the
    // name. Tab from the name enters its links, Shift+Tab from the first link
    // returns to the name, and Tab from the last link closes the popover and
    // continues after the name.
    function handleTab(event) {
      var focusable = getFocusableInPopover();
      if (focusable.length === 0) {
        return;
      }

      var current = document.activeElement;
      if (current === element && !event.shiftKey) {
        event.preventDefault();
        focusable[0].focus();
      } else if (current === focusable[0] && event.shiftKey) {
        event.preventDefault();
        element.focus();
      } else if (current === focusable[focusable.length - 1] && !event.shiftKey) {
        // Without preventDefault the browser moves on from the name
        closePopover(true);
      }
    }

    var popoverState = {
      close: closePopover,
      handleTab: handleTab,
      contains: function (target) {
        var popoverElement = getPopoverElement();
        return element.contains(target) || Boolean(popoverElement && popoverElement.contains(target));
      },
    };

    function openPopover() {
      var userId = element.getAttribute('data-userid');
      if (!userId) {
        return;
      }

      var cacheKey = String(userId);
      // An empty response means the viewer may not see this user's details
      if (userDetailsCache.get(cacheKey) === '') {
        return;
      }

      if (activeUserDetailsPopover && activeUserDetailsPopover !== popoverState) {
        activeUserDetailsPopover.close(false);
      }

      isOpen = true;
      element.setAttribute('aria-expanded', 'true');
      activeUserDetailsPopover = popoverState;

      if (userDetailsCache.has(cacheKey)) {
        showContent(userDetailsCache.get(cacheKey));
        return;
      }

      showContent(getUserDetailsLoadingHtml());
      requestController = new AbortController();
      var controller = requestController;
      fetch('ajax/user_details.php?uid=' + encodeURIComponent(userId), {
        method: 'GET',
        credentials: 'same-origin',
        signal: controller.signal,
      })
        .then(function (response) {
          if (!response.ok) {
            throw new Error('Unable to load user details: ' + response.status);
          }
          return response.text();
        })
        .then(function (content) {
          var trimmed = content.trim();
          userDetailsCache.set(cacheKey, trimmed);
          if (!isOpen) {
            return;
          }
          if (trimmed === '') {
            closePopover(false);
          } else {
            replaceOpenContent(trimmed);
          }
        })
        .catch(function (error) {
          if (error.name !== 'AbortError' && isOpen) {
            replaceOpenContent(getUserDetailsErrorHtml());
          }
        })
        .finally(function () {
          if (requestController === controller) {
            requestController = null;
          }
        });
    }

    function togglePopover() {
      if (isOpen) {
        closePopover(false);
      } else {
        openPopover();
      }
    }

    element.addEventListener('click', function (event) {
      if (settings.preventClick) {
        event.preventDefault();
      }
      togglePopover();
    });

    // role="button" promises activation with Space, which links lack
    element.addEventListener('keydown', function (event) {
      if (event.key === ' ' && element.tagName !== 'BUTTON') {
        event.preventDefault();
        togglePopover();
      }
    });

    if (element.tagName !== 'BUTTON') {
      element.setAttribute('role', 'button');
    }
    element.setAttribute('aria-expanded', 'false');
    element.dataset.userDetailsBound = '1';
  });
};

window.bindUserDetails(document.querySelectorAll('#userName, .bindableUser'));
