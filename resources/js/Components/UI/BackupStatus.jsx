import React from 'react';
import { HiCheckCircle, HiExclamation } from 'react-icons/hi';

const PROBLEM = {
    never: 'There is no daily backup yet. If the server breaks, all bills, dues and stock are lost.',
    failed: 'The last backup did not work.',
    late: 'The daily backup has stopped running.',
};

/** Whether last night's backup worked. `backup` comes from BackupStatusService. */
const BackupStatus = ({ backup }) => {
    const last = backup.last_success && `Last good backup: ${backup.last_success}.`;

    if (backup.state === 'ok') {
        return <p className="mb-6 flex items-center gap-2 text-sm text-green-700 dark:text-green-400"><HiCheckCircle className="h-5 w-5 shrink-0" /> Daily backup works. {last}</p>;
    }

    return (
        <div className="mb-6 flex items-start gap-2 rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-800 dark:border-red-700 dark:bg-red-900/30 dark:text-red-300">
            <HiExclamation className="mt-0.5 h-5 w-5 shrink-0" />
            <span><b>{PROBLEM[backup.state]}</b> {backup.reason} {last} See &quot;Daily backup&quot; in README.md.</span>
        </div>
    );
};

export default BackupStatus;
