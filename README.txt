Regex Redirect module for redirecting with regex patterns.

==========================================================

This module is the extension of the redirect module for regular expressions.
Some classes extend the corresponding redirect classes, and some are mostly
based on them. Some of the todo's in this module should be done once the
redirect module has fixed them. The same goes for \Drupal calls that need to
be replaced by dependency injections.

The redirect source should be a regex in its entirety and does not allow for
queries. The redirect url should be a regular internal url with the specified
source named captures between angular brackets.