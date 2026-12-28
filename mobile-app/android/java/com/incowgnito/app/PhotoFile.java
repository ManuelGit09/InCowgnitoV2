package com.incowgnito.app;

import android.content.ContentProvider;
import android.content.ContentValues;
import android.content.Context;
import android.database.Cursor;
import android.database.MatrixCursor;
import android.net.Uri;
import android.os.ParcelFileDescriptor;
import android.provider.OpenableColumns;
import java.io.File;
import java.io.FileNotFoundException;

/** The one file in which the phone's camera puts a photo for the app. */
public class PhotoFile extends ContentProvider {
    static final Uri PLACE = Uri.parse("content://com.incowgnito.app.photo/photo.jpg");

    static File file(Context c) { return new File(c.getCacheDir(), "photo.jpg"); }

    @Override public boolean onCreate() { return true; }
    @Override public String getType(Uri uri) { return "image/jpeg"; }
    @Override public ParcelFileDescriptor openFile(Uri uri, String mode) throws FileNotFoundException {
        return ParcelFileDescriptor.open(file(getContext()), ParcelFileDescriptor.parseMode(mode));
    }
    @Override public Cursor query(Uri uri, String[] columns, String a, String[] b, String c) {
        MatrixCursor one = new MatrixCursor(new String[] { OpenableColumns.DISPLAY_NAME, OpenableColumns.SIZE });
        one.addRow(new Object[] { "photo.jpg", file(getContext()).length() });
        return one;
    }
    @Override public Uri insert(Uri uri, ContentValues values) { return null; }
    @Override public int delete(Uri uri, String a, String[] b) { return 0; }
    @Override public int update(Uri uri, ContentValues values, String a, String[] b) { return 0; }
}
