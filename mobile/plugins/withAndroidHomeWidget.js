const fs = require('fs');
const path = require('path');
const { withAndroidManifest, withDangerousMod } = require('expo/config-plugins');

const WIDGET_PROVIDER_CLASS = 'HospisstantWidgetProvider';

function ensureDir(dirPath) {
  fs.mkdirSync(dirPath, { recursive: true });
}

function withWidgetManifest(config) {
  return withAndroidManifest(config, (modConfig) => {
    const manifest = modConfig.modResults;
    const mainApplication = manifest.manifest.application?.[0];
    if (!mainApplication) {
      return modConfig;
    }

    mainApplication.receiver = mainApplication.receiver || [];
    const receiverName = `.${WIDGET_PROVIDER_CLASS}`;
    const alreadyExists = mainApplication.receiver.some(
      (r) => r.$ && r.$['android:name'] === receiverName
    );

    if (!alreadyExists) {
      mainApplication.receiver.push({
        $: {
          'android:name': receiverName,
          'android:exported': 'true',
          'android:label': 'Hospisstant Quick Scan',
        },
        'intent-filter': [
          {
            action: [
              {
                $: {
                  'android:name': 'android.appwidget.action.APPWIDGET_UPDATE',
                },
              },
            ],
          },
        ],
        'meta-data': [
          {
            $: {
              'android:name': 'android.appwidget.provider',
              'android:resource': '@xml/hospisstant_widget_info',
            },
          },
        ],
      });
    }

    return modConfig;
  });
}

function withWidgetFiles(config) {
  return withDangerousMod(config, [
    'android',
    async (modConfig) => {
      const projectRoot = modConfig.modRequest.projectRoot;
      const packageName = modConfig.android?.package || 'np.com.suminshrestha.hospisstant';
      const packagePath = packageName.replace(/\./g, '/');

      const androidMain = path.join(projectRoot, 'android', 'app', 'src', 'main');
      const javaDir = path.join(androidMain, 'java', packagePath);
      const layoutDir = path.join(androidMain, 'res', 'layout');
      const drawableDir = path.join(androidMain, 'res', 'drawable');
      const xmlDir = path.join(androidMain, 'res', 'xml');

      ensureDir(javaDir);
      ensureDir(layoutDir);
      ensureDir(drawableDir);
      ensureDir(xmlDir);

      // 1. Kotlin AppWidgetProvider
      const kotlinCode = `package ${packageName}

import android.app.PendingIntent
import android.appwidget.AppWidgetManager
import android.appwidget.AppWidgetProvider
import android.content.Context
import android.content.Intent
import android.widget.RemoteViews

class ${WIDGET_PROVIDER_CLASS} : AppWidgetProvider() {
    override fun onUpdate(
        context: Context,
        appWidgetManager: AppWidgetManager,
        appWidgetIds: IntArray
    ) {
        for (appWidgetId in appWidgetIds) {
            updateAppWidget(context, appWidgetManager, appWidgetId)
        }
    }

    companion object {
        fun updateAppWidget(
            context: Context,
            appWidgetManager: AppWidgetManager,
            appWidgetId: Int
        ) {
            val intent = Intent(context, MainActivity::class.java).apply {
                flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP
                putExtra("hospisstant_action", "quick_scan")
            }

            val pendingIntent = PendingIntent.getActivity(
                context,
                appWidgetId,
                intent,
                PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
            )

            val views = RemoteViews(context.packageName, R.layout.widget_hospisstant)
            views.setOnClickPendingIntent(R.id.widget_root, pendingIntent)
            views.setOnClickPendingIntent(R.id.widget_scan_btn, pendingIntent)

            appWidgetManager.updateAppWidget(appWidgetId, views)
        }
    }
}
`;
      fs.writeFileSync(path.join(javaDir, `${WIDGET_PROVIDER_CLASS}.kt`), kotlinCode, 'utf8');

      // 2. Drawables
      const widgetBgXml = `<?xml version="1.0" encoding="utf-8"?>
<shape xmlns:android="http://schemas.android.com/apk/res/android" android:shape="rectangle">
    <solid android:color="#0B1120" />
    <corners android:radius="20dp" />
    <stroke android:width="1.5dp" android:color="#164E63" />
</shape>
`;
      fs.writeFileSync(path.join(drawableDir, 'widget_bg.xml'), widgetBgXml, 'utf8');

      const widgetCtaBgXml = `<?xml version="1.0" encoding="utf-8"?>
<shape xmlns:android="http://schemas.android.com/apk/res/android" android:shape="rectangle">
    <solid android:color="#0891B2" />
    <corners android:radius="14dp" />
</shape>
`;
      fs.writeFileSync(path.join(drawableDir, 'widget_cta_bg.xml'), widgetCtaBgXml, 'utf8');

      // 3. Layout XML
      const layoutXml = `<?xml version="1.0" encoding="utf-8"?>
<LinearLayout xmlns:android="http://schemas.android.com/apk/res/android"
    android:id="@+id/widget_root"
    android:layout_width="match_parent"
    android:layout_height="match_parent"
    android:background="@drawable/widget_bg"
    android:gravity="center_vertical"
    android:orientation="horizontal"
    android:padding="14dp">

    <ImageView
        android:layout_width="42dp"
        android:layout_height="42dp"
        android:contentDescription="Hospisstant Icon"
        android:src="@mipmap/ic_launcher" />

    <LinearLayout
        android:layout_width="0dp"
        android:layout_height="wrap_content"
        android:layout_marginStart="12dp"
        android:layout_marginEnd="10dp"
        android:layout_weight="1"
        android:orientation="vertical">

        <TextView
            android:layout_width="wrap_content"
            android:layout_height="wrap_content"
            android:text="Hospisstant"
            android:textColor="#F8FAFC"
            android:textSize="15sp"
            android:textStyle="bold" />

        <TextView
            android:layout_width="wrap_content"
            android:layout_height="wrap_content"
            android:layout_marginTop="2dp"
            android:text="Bir Hospital Lab Report"
            android:textColor="#94A3B8"
            android:textSize="11sp" />
    </LinearLayout>

    <TextView
        android:id="@+id/widget_scan_btn"
        android:layout_width="wrap_content"
        android:layout_height="wrap_content"
        android:background="@drawable/widget_cta_bg"
        android:paddingStart="14dp"
        android:paddingTop="9dp"
        android:paddingEnd="14dp"
        android:paddingBottom="9dp"
        android:text="Scan"
        android:textColor="#FFFFFF"
        android:textSize="13sp"
        android:textStyle="bold" />
</LinearLayout>
`;
      fs.writeFileSync(path.join(layoutDir, 'widget_hospisstant.xml'), layoutXml, 'utf8');

      // 4. AppWidgetProviderInfo XML
      const widgetInfoXml = `<?xml version="1.0" encoding="utf-8"?>
<appwidget-provider xmlns:android="http://schemas.android.com/apk/res/android"
    android:description="@string/app_name"
    android:initialLayout="@layout/widget_hospisstant"
    android:minWidth="220dp"
    android:minHeight="64dp"
    android:resizeMode="horizontal"
    android:targetCellWidth="4"
    android:targetCellHeight="1"
    android:updatePeriodMillis="86400000"
    android:widgetCategory="home_screen" />
`;
      fs.writeFileSync(path.join(xmlDir, 'hospisstant_widget_info.xml'), widgetInfoXml, 'utf8');

      return modConfig;
    },
  ]);
}

module.exports = function withAndroidHomeWidget(config) {
  config = withWidgetManifest(config);
  config = withWidgetFiles(config);
  return config;
};
