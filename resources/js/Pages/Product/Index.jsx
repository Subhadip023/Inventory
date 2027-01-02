import DashboardLayout from '@/Layouts/DashboardLayout';
import React, { useState } from 'react';
import { Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow, Tooltip } from "flowbite-react";
import { Button } from "flowbite-react";
import { Link, router, useForm, usePage } from '@inertiajs/react';

import CardContainer from '@/Components/UI/CardContainer';
import Icons from '@/Components/UI/Icons';
import OwnProductModal from '@/Components/Modal/OwnProductModal';
import { formatCurrency } from '@/utils/formatCurrency';
const Index = ({ products, canManageStock }) => {

  const { can_add_own_products: isOwner } = usePage().props;
  const [changing, setChanging] = useState(null);
  const deleteFrom = useForm();
  const deleteProduct = (id) => {

    deleteFrom.delete(route('products.destroy', id));

  }
  return (
    <DashboardLayout head={"Dashboard | Product"}>
      <OwnProductModal show={changing !== null} onClose={() => setChanging(null)} product={changing} onSaved={() => router.reload({ only: ['products'] })} />
      <div className='flex flex-wrap items-center justify-between gap-3'>
        <h1 className="text-2xl sm:text-3xl font-bold text-mainColor">Products</h1>
        {/* New products come in with their first stock batch. */}
        {canManageStock && <Button as={Link} href={route('batches.index', { add: 1 })} color="green">Add Product / Stock</Button>}
      </div>
      <CardContainer className='min-h-48'>
        {products.length > 0 && <Table hoverable>
          <TableHead>
            <TableRow >
              <TableHeadCell>Product name</TableHeadCell>
              <TableHeadCell className="hidden md:table-cell">Description</TableHeadCell>
              <TableHeadCell>Quantity</TableHeadCell>
              <TableHeadCell>Price</TableHeadCell>
              {canManageStock && <TableHeadCell>
                Actions
              </TableHeadCell>}
            </TableRow>
          </TableHead>
          <TableBody className="divide-y">
            {products.map((product) => (
              <TableRow key={product.id}>
                <TableCell className="py-4">
                  <div className="text-sm text-gray-900 dark:text-white">{product.universal_product.name}</div>
                  {!product.universal_product.is_active && (
                    <div className="text-xs text-amber-700 dark:text-amber-400">
                      Only your shop
                      {isOwner && <button type="button" className="ml-2 text-blue-600 hover:underline dark:text-blue-400" onClick={() => setChanging(product.universal_product)}>Change details</button>}
                    </div>
                  )}
                </TableCell>

                <TableCell className="hidden py-4 md:table-cell">
                  <div className="text-sm text-gray-900 dark:text-white">{product.universal_product.description == ' ' ? 'No description' : product.universal_product.description}</div>
                </TableCell>
                <TableCell className="whitespace-nowrap py-4">
                  <div className="text-sm text-gray-900 dark:text-white">{product.quantity}</div>
                </TableCell>
                <TableCell className="whitespace-nowrap py-4">
                  <div className="text-sm text-gray-900 dark:text-white">{formatCurrency(product.price)}</div>
                </TableCell>
                {canManageStock && <TableCell className="whitespace-nowrap py-4 flex items-center justify-center gap-x-2 ">
                  <div className="text-sm text-gray-900 dark:text-white duration-200">
                    <Link href={route('products.edit', product.id)} ><Icons name="edit" /></Link>
                  </div>
                  <div className="text-sm text-gray-900 dark:text-white mt-1">
                    <button onClick={() => deleteProduct(product.id)} ><Icons name="delete" /></button>
                  </div>
                </TableCell>}
              </TableRow>
            ))}

          </TableBody>
        </Table>}
        {products.length == 0 && <div className='text-3xl text-rose-500 text-bold flex items-center justify-center '>No Product Found</div>}
      </CardContainer>
    </DashboardLayout>
  );
}

export default Index;
