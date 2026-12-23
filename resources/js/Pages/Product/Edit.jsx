import DashboardLayout from '@/Layouts/DashboardLayout';
import React from 'react';
import { Button, Label, TextInput, Textarea, Card } from 'flowbite-react';
import { useForm } from '@inertiajs/react';
import FormSelect from '@/Components/Form/FormSelect';
import SaveButton from '@/Components/Buttons/SaveButton';

const Edit = ({product, unit, units}) => {
    const productName = product.universal_product?.name ?? '';
    const {data,setData,put,processing,errors}=useForm({
        sku :   product.sku ?? '',
        unit :  unit,
        price : product.price ?? '',
    });

    const submit = (e) => {
        e.preventDefault();
        put(route('products.update',product.id));
    }
  return (
    <DashboardLayout>
      <div className="max-w-3xl mx-auto p-6">
        <Card className="shadow-md">
          <h2 className="text-2xl font-semibold mb-4">Update {productName}</h2>
          <form className="flex flex-col gap-4" onSubmit={submit}>
            {/* Product Name (comes from the universal catalogue, not editable per shop) */}
            <div>
              <Label htmlFor="name">Product Name</Label>
              <TextInput id="name" value={productName} type="text" disabled />
            </div>

            {/* SKU */}
            <div>
              <Label htmlFor="sku">SKU</Label>
              <TextInput id="sku" type="text" placeholder="Unique product code" required value={data.sku} onChange={(e) => setData('sku', e.target.value)} />
              <div className="text-red-600 dark:text-red-400">{errors.sku}</div>
            </div>

            {/* Unit */}
            <div>
              <FormSelect id="unit" label="Unit" options={units.map((u) => ({ id: u, name: u }))} value={data.unit} onChange={(e) => setData('unit', e.target.value)} error={errors.unit} />
              <p className="text-sm text-gray-500 dark:text-gray-400">What one of it is. Printed on bills after the quantity. Stock and prices must be for the same unit.</p>
            </div>

            {/* Price */}
            <div>
              <Label htmlFor="price">Price</Label>
              <TextInput id="price" type="number" step="0.01" min="0" placeholder="0.00" required  value={data.price} onChange={(e) => setData('price', e.target.value)}/>
                <div className='text-red-600 dark:text-red-400'>{errors.price}</div>
            </div>

            {/* Stock is managed through batches */}
            <div>
              <Label htmlFor="quantity">Quantity in stock</Label>
              <TextInput id="quantity" type="number" value={product.quantity ?? 0} disabled />
              <p className="text-sm text-gray-500 dark:text-gray-400 mt-1">Stock is managed from the Batches page.</p>
            </div>

            {/* Submit Button */}
            <div className="flex justify-end">
              {/* <Button color={'green'} type="submit" disabled={processing}>{processing?'Updating...':'Update Product'}</Button> */}
              <SaveButton color={'green'} type="submit" disabled={processing}>{processing?'Updating...':'Update Product'}</SaveButton>
            </div>
          </form>
        </Card>
      </div>
    </DashboardLayout>
  );
};

export default Edit;
