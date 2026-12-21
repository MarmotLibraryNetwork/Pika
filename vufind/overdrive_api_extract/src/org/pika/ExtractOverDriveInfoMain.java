/*
 * Copyright (C) 2023  Marmot Library Network
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

package org.pika;

import java.io.*;
import java.sql.Connection;
import java.sql.DriverManager;
import java.sql.SQLException;
import java.util.Arrays;
import java.util.Date;

// Import log4j classes.
import org.apache.logging.log4j.Logger;
import org.apache.logging.log4j.LogManager;


public class ExtractOverDriveInfoMain {
	private static Logger              logger;
	private static String              serverName;
	private static Connection          pikaConn;
	private static PikaSystemVariables systemVariables;

	public static void main(String[] args) {
		if (args.length == 0) {
			System.out.println("The name of the server to extract OverDrive data for must be provided as the first parameter.");
			System.exit(1);
		}
		//System.out.println("Starting overdrive extract");

		serverName = args[0];
		args       = Arrays.copyOfRange(args, 1, args.length);
		boolean doFullReload          = false;
		int     fullReloadCollection  = ExtractOverDriveInfo.ALL_COLLECTIONS;
		String  individualIdToProcess = null;
		if (args.length == 1) {
			//Check to see if we got a full reload parameter
			String firstArg = args[0].replaceAll("\\s", "");
			if (firstArg.matches("^fullReload(=true|1)?$")) {
				doFullReload = true;

			} else if (firstArg.matches("^fullReloadCollection=\\d+$")) {
				// Full reload of only one shared collection (and its Advantage accounts):
				// N is the 1-based position of the account in the [OverDrive] accountId setting
				doFullReload         = true;
				fullReloadCollection = Integer.parseInt(firstArg.substring(firstArg.indexOf('=') + 1));

			} else if (firstArg.equals("fullReloadAlternate")) {
				// Full reload of the next shared collection after the one reloaded last time,
				// so that each run only reloads one collection
				doFullReload         = true;
				fullReloadCollection = ExtractOverDriveInfo.ALTERNATE_COLLECTIONS;

			}else if (firstArg.equals("singleWork")){
				//Process a specific overdrive title

				//Prompt for the overdrive Id to process
				System.out.print("Enter the Overdrive ID of the record to update from OverDrive: ");

				//  open up standard input
				BufferedReader br = new BufferedReader(new InputStreamReader(System.in));

				//  read the work from the command-line; need to use try/catch with the
				//  readLine() method
				try {
					individualIdToProcess = br.readLine().trim();
				} catch (IOException ioe) {
					System.out.println("IO error trying to read the work to process!");
					System.exit(1);
				}
			}
		}


		// Initialize the logger
		File log4jFile = new File("../../sites/" + serverName + "/conf/log4j2.overdrive_extract.xml");
		if (log4jFile.exists()) {
			System.setProperty("log4j.pikaSiteName", serverName);
			System.setProperty("log4j.configurationFile", log4jFile.getAbsolutePath());
			logger = LogManager.getLogger();
		} else {
			System.out.println("Could not find log4j configuration " + log4jFile);
			System.exit(1);
		}

		Date currentTime = new Date();
		logger.info("Starting OverDrive Extract {}", currentTime);

//		// Setup the MySQL driver
//		try {
//			// The newInstance() call is a work around for some
//			// broken Java implementations
//			Class.forName("com.mysql.jdbc.Driver").newInstance();
//
//			if (logger.isDebugEnabled()) {
//				logger.debug("Loaded driver for MySQL");
//			}
//		} catch (Exception e) {
//			logger.error("Could not load driver for MySQL, exiting.", e);
//			return;
//		}
		// Read the base INI file to get information about the server (current directory/cron/config.ini)
		PikaConfigIni.loadConfigFile("config.ini", serverName, logger);

		String databaseConnectionInfo = PikaConfigIni.getIniValue("Database", "database_vufind_jdbc");
		if (databaseConnectionInfo == null || databaseConnectionInfo.isEmpty()) {
			logger.error("Pika Database connection information not found in Database Section.  Please specify connection information in database_vufind_jdbc.");
			System.exit(1);
		}
		try {
			pikaConn = DriverManager.getConnection(databaseConnectionInfo);
		} catch (SQLException e) {
			logger.error("Could not connect to pika database : {}", e.getMessage());
			System.exit(2); // Exiting with a status code of 2 so that our executing bash scripts knows there has been a database communication error
		}


		//Connect to the database
		String econtentConnectionInfo = PikaConfigIni.getIniValue("Database", "database_econtent_jdbc");
		if (econtentConnectionInfo == null || econtentConnectionInfo.isEmpty()) {
			logger.error("eContent Database connection information not found in General Settings.  Please specify connection information in a database key.");
			return;
		}

		Connection econtentConn;
		try {
			econtentConn = DriverManager.getConnection(econtentConnectionInfo);
		} catch (SQLException e) {
			logger.error("Could not connect to eContent database : {}", e.getMessage());
			System.exit(2); // Exiting with a status code of 2 so that our executing bash scripts knows there has been a database communication error
			return;
		}

		OverDriveExtractLogEntry logEntry = new OverDriveExtractLogEntry(econtentConn, logger);
		if (!logEntry.saveResults()) {
			logger.error("Could not save log entry to database, quitting");
			return;
		}

		systemVariables = new PikaSystemVariables(logger, pikaConn);

		if (PikaConfigIni.getBooleanIniValue("OverDrive", "offline")){
			String note = "OverDrive Offline Mode is currently on. Pausing for 1 minute";
			logger.info(note);
			logEntry.addNote(note);
			logEntry.saveResults();
			try {
				Thread.sleep(60000);
			} catch (Exception e) {
				logger.error("Sleep was interrupted while pausing in OverDrive Extract.");
			}
		} else {
			// Normal operation
			ExtractOverDriveInfo extractor = new ExtractOverDriveInfo();
			extractor.extractOverDriveInfo(systemVariables, pikaConn, econtentConn, logEntry, doFullReload, fullReloadCollection, individualIdToProcess);
		}

		logEntry.setFinished();
		String message = "Finished OverDrive extraction";
		logEntry.addNote(message);
		logEntry.saveResults();
		if (logger.isInfoEnabled()) {
			logger.info(message);
			Date endTime     = new Date();
			long elapsedTime = (endTime.getTime() - currentTime.getTime()) / 1000;
			logger.info("Elapsed time " + String.format("%f2", ((float) elapsedTime / 60f)) + " minutes");
		}
	}

}
