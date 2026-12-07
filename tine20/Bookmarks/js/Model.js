Ext.ns('Tine.Bookmarks.Model');

/**
 * @namespace Tine.Bookmarks.Model
 * @class Tine.Bookmarks.Model.BookmarkMixin
 *
 */
Tine.Bookmarks.Model.BookmarkMixin = {
  statics: {
    getDefaultData: function (defaults) {
      // the folder selected in the tree (like in the other apps), the personal default folder otherwise - the
      // generic fallback looks for "defaultBookmarkContainer", the registry has "defaultBookmarksContainer"
      const dd = Tine.Tinebase.data.Record.getDefaultData(Tine.Bookmarks.Model.Bookmark, defaults);
      if (!dd.container_id) {
        dd.container_id = Tine.Bookmarks.registry.get('defaultBookmarksContainer');
      }
      return dd;
    }
  }
}
