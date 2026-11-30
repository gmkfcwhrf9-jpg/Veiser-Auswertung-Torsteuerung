# Veiser Toranalyse 1.1
Symcon 9, eigenstaendige Modulbibliothek. ZIP entpacken und Inhalt als Git-Repository im Modul-Control einbinden. Instanz anlegen, mindestens Tor geschlossen als Boolean-Signal, weitere Signale optional und Polaritaeten einstellen. Keine festen IDs. Befehle muessen Variablenupdates ausloesen. Die Betriebsart ist bedienbar, aber beide Modi bleiben in diesem Prototyp rein beobachtend. Keine Ausgabe an LOGO. Statistik zaehlt Verlassen der geschlossenen Position einmal pro Zyklus, klassifiziert nach erreichter Position. Befehle innerhalb des Zusammenfassungsfensters gelten als eine Anforderung. Nicht klassifizierte Zyklen bleiben sichtbar. Empfehlungen aus 15-Minuten-Befehlsintervallen, maximal 90 Tage Historie, mindestens drei beobachtete Tage pro Wochentag. Neustart-/Konfigurationstage werden nicht zum Lernen genutzt. Speicherung aggregiert pro Tag, aktuelles und vorheriges Kalenderjahr, Protokoll 200 Eintraege. Keine Archivinstanz erforderlich. Durchfahrten ohne Befehl und gemeinsame Daueröffnungsquelle sind nicht erkennbar. Keine Laufzeitpruefung auf Symbox erfolgt.

Version 1.1: Nicht zugewiesene optionale Signale werden ignoriert. Zugewiesene ungültige oder doppelte IDs bleiben Konfigurationsfehler. Ohne Befehle Lernen aus Öffnungen; Tage mit bekannter Daueröffnung werden dabei ausgeschlossen. Ohne Daueröffnungssignal sind solche Zeiten nicht erkennbar. Bei geänderter Signalkonfiguration beginnt die Lernstichprobe neu, Statistik bleibt erhalten. Keine Schaltausgabe.

## v1.2
VM_UPDATE for all signals; non-command signals require changed flag (Data[1]).


## 1.3
Signaldiagnose, unabhängige Ereignisverarbeitung, Vergleich gespeicherter Signalzustände, Erhalt laufender Zyklen bei unveränderter Konfiguration. Automatische Schaltung weiterhin gesperrt. Keine explizite Hilfsinstanzerstellung im Modul.
