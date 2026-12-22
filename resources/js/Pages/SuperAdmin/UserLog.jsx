import React from 'react'
import DashboardLayout from '@/Layouts/DashboardLayout';
import { Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow } from "flowbite-react";
import CardContainer from '@/Components/UI/CardContainer';
import { Link } from '@inertiajs/react';
import { formatToIST } from '@/utils/formatToIST';

export default function UserLog({ allLogs,view=true}) {
  return (
    <DashboardLayout head="User Activity">
      <CardContainer className='w-full h-fit my-auto'>
        <div className='mt-2 mb-4'>
          <h1 className="text-2xl sm:text-3xl font-bold text-mainColor">User Activity</h1>

        </div>
        <Table hoverable>
          <TableHead>
            <TableRow>
              <TableHeadCell>Time (IST)</TableHeadCell>
              <TableHeadCell>User Name</TableHeadCell>
              <TableHeadCell>Activity</TableHeadCell>
              <TableHeadCell>Description</TableHeadCell>
              <TableHeadCell>IP Address</TableHeadCell>
              <TableHeadCell>Browser</TableHeadCell>

              {view &&<TableHeadCell>
                <span className="sr-only">Edit</span>
              </TableHeadCell>}
            </TableRow>
          </TableHead>
          <TableBody className="divide-y">
            {allLogs.map((log) => (
              <TableRow key={log.id}>
                <TableCell className="whitespace-nowrap py-4">
                  <div className="text-sm text-gray-900  dark:text-white">{formatToIST(log.activity_time)}</div>
                </TableCell>
                <TableCell className="whitespace-nowrap py-4">
                  <div className="text-sm text-gray-900  dark:text-white">{log.user.name} </div>
                </TableCell>
                <TableCell className="whitespace-nowrap py-4">
                  <div className="text-sm text-gray-900  dark:text-white">{log.activity_type} </div>
                </TableCell>
                <TableCell className="min-w-40 py-4">
                  <div className="text-sm text-gray-900  dark:text-white">{log.description} </div>
                </TableCell>
                <TableCell className="whitespace-nowrap py-4">
                  <div className="text-sm text-gray-900  dark:text-white">{log.ip_address} </div>
                </TableCell>
                <TableCell className="min-w-56 py-4">
                  <div className="line-clamp-2 break-all text-xs" title={log.user_agent}>{log.user_agent} </div>
                </TableCell>
                {view && <TableCell className="whitespace-nowrap py-4">
                  <div className="text-sm text-gray-900  dark:text-white">
                    <Link href={route('superadmin.all-activity-user', log.user.id)}>
                      View
                    </Link>
                  </div>
                </TableCell>}


              </TableRow>
            ))}

          </TableBody>
        </Table>
      </CardContainer>
    </DashboardLayout>
  )
}
